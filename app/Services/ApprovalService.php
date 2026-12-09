<?php

namespace App\Services;

use App\Contracts\Approvable;
use App\Models\ApprovalAction;
use App\Models\ApprovalRequest;
use App\Models\ApprovalWorkflow;
use App\Models\ApprovalWorkflowStep;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Permission\PermissionRegistrar;

class ApprovalService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function submit(
        Model&Approvable $approvable,
        User $requester,
        ?string $notes = null,
        ?string $workflowCode = null,
    ): ApprovalRequest {
        $companyId = (int) ($approvable->getAttribute('company_id') ?? $this->tenantContext->getCompanyId());

        if (! $companyId) {
            throw new InvalidArgumentException('Cannot submit an approval request without a company context.');
        }

        $existingPending = ApprovalRequest::withoutGlobalScopes()
            ->where('approvable_type', $approvable->getMorphClass())
            ->where('approvable_id', $approvable->getKey())
            ->whereIn('status', [ApprovalRequest::STATUS_PENDING, ApprovalRequest::STATUS_IN_PROGRESS])
            ->exists();

        if ($existingPending) {
            throw new InvalidArgumentException('An active approval request already exists for this record.');
        }

        $workflowQuery = ApprovalWorkflow::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('approvable_type', $approvable->getMorphClass())
            ->where('is_active', true);

        if ($workflowCode !== null) {
            $workflowQuery->where('code', $workflowCode);
        }

        $workflow = $workflowQuery->first();

        if (! $workflow) {
            throw new InvalidArgumentException('No active approval workflow configured for ' . class_basename($approvable) . '.');
        }

        $amount = $approvable->getApprovableAmount();
        $currency = $approvable->getApprovableCurrency();
        $steps = $workflow->stepsForAmount($amount);

        return DB::transaction(function () use ($approvable, $companyId, $workflow, $requester, $amount, $currency, $notes, $steps): ApprovalRequest {
            if ($steps->isEmpty()) {
                $request = ApprovalRequest::create([
                    'company_id' => $companyId,
                    'workflow_id' => $workflow->id,
                    'approvable_type' => $approvable->getMorphClass(),
                    'approvable_id' => $approvable->getKey(),
                    'requested_by' => $requester->id,
                    'status' => ApprovalRequest::STATUS_APPROVED,
                    'current_step_order' => null,
                    'amount' => $amount,
                    'currency' => $currency,
                    'notes' => $notes,
                    'submitted_at' => now(),
                    'completed_at' => now(),
                ]);

                $approvable->onApprovalCompleted($request);

                return $request;
            }

            /** @var ApprovalWorkflowStep $firstStep */
            $firstStep = $steps->first();

            $request = ApprovalRequest::create([
                'company_id' => $companyId,
                'workflow_id' => $workflow->id,
                'approvable_type' => $approvable->getMorphClass(),
                'approvable_id' => $approvable->getKey(),
                'requested_by' => $requester->id,
                'status' => ApprovalRequest::STATUS_IN_PROGRESS,
                'current_step_order' => $firstStep->step_order,
                'amount' => $amount,
                'currency' => $currency,
                'notes' => $notes,
                'submitted_at' => now(),
            ]);

            $approvable->onApprovalSubmitted($request);

            return $request;
        });
    }

    public function approve(ApprovalRequest $request, User $actor, ?string $comment = null): ApprovalRequest
    {
        $step = $this->authorizeStepAction($request, $actor);

        return DB::transaction(function () use ($request, $step, $actor, $comment): ApprovalRequest {
            ApprovalAction::create([
                'approval_request_id' => $request->id,
                'step_id' => $step->id,
                'step_order' => $step->step_order,
                'actor_id' => $actor->id,
                'action' => 'approved',
                'comment' => $comment,
                'acted_at' => now(),
            ]);

            $nextStep = $request->workflow
                ->stepsForAmount((float) $request->amount)
                ->first(fn (ApprovalWorkflowStep $s): bool => $s->step_order > $step->step_order);

            if ($nextStep) {
                $request->update([
                    'status' => ApprovalRequest::STATUS_IN_PROGRESS,
                    'current_step_order' => $nextStep->step_order,
                ]);
            } else {
                $request->update([
                    'status' => ApprovalRequest::STATUS_APPROVED,
                    'current_step_order' => null,
                    'completed_at' => now(),
                ]);

                $approvable = $request->approvable;
                if ($approvable instanceof Approvable) {
                    $approvable->onApprovalCompleted($request);
                }
            }

            return $request->fresh(['actions', 'workflow.steps']);
        });
    }

    public function reject(ApprovalRequest $request, User $actor, string $comment): ApprovalRequest
    {
        $step = $this->authorizeStepAction($request, $actor);

        return DB::transaction(function () use ($request, $step, $actor, $comment): ApprovalRequest {
            ApprovalAction::create([
                'approval_request_id' => $request->id,
                'step_id' => $step->id,
                'step_order' => $step->step_order,
                'actor_id' => $actor->id,
                'action' => 'rejected',
                'comment' => $comment,
                'acted_at' => now(),
            ]);

            $request->update([
                'status' => ApprovalRequest::STATUS_REJECTED,
                'current_step_order' => null,
                'completed_at' => now(),
            ]);

            $approvable = $request->approvable;
            if ($approvable instanceof Approvable) {
                $approvable->onApprovalRejected($request);
            }

            return $request->fresh(['actions', 'workflow.steps']);
        });
    }

    public function cancel(ApprovalRequest $request, User $actor, ?string $comment = null): ApprovalRequest
    {
        if (! $request->isPending()) {
            throw new InvalidArgumentException('Only pending or in-progress requests can be cancelled.');
        }

        $isOwner = $this->userHasRoleInCompany($actor, 'Owner', (int) $request->company_id);
        if ((int) $request->requested_by !== (int) $actor->id && ! $isOwner) {
            throw new AuthorizationException('Only the requester or company Owner can cancel this approval request.');
        }

        return DB::transaction(function () use ($request, $actor, $comment): ApprovalRequest {
            ApprovalAction::create([
                'approval_request_id' => $request->id,
                'step_id' => $request->currentStep()?->id,
                'step_order' => $request->current_step_order ?? 0,
                'actor_id' => $actor->id,
                'action' => 'cancelled',
                'comment' => $comment,
                'acted_at' => now(),
            ]);

            $request->update([
                'status' => ApprovalRequest::STATUS_CANCELLED,
                'current_step_order' => null,
                'completed_at' => now(),
            ]);

            $approvable = $request->approvable;
            if ($approvable instanceof Approvable) {
                $approvable->onApprovalCancelled($request);
            }

            return $request->fresh(['actions']);
        });
    }

    public function userCanActOn(ApprovalRequest $request, User $user): bool
    {
        if (! $request->isPending()) {
            return false;
        }

        $step = $request->currentStep();
        if (! $step) {
            return false;
        }

        if (! $step->allow_self_approval && (int) $request->requested_by === (int) $user->id) {
            return false;
        }

        return $this->userHasRoleInCompany($user, $step->role_name, (int) $request->company_id);
    }

    private function authorizeStepAction(ApprovalRequest $request, User $actor): ApprovalWorkflowStep
    {
        if (! $request->isPending()) {
            throw new InvalidArgumentException('This approval request is already ' . $request->status . '.');
        }

        $step = $request->currentStep();
        if (! $step) {
            throw new InvalidArgumentException('Current approval step could not be resolved.');
        }

        if (! $step->allow_self_approval && (int) $request->requested_by === (int) $actor->id) {
            throw new AuthorizationException('Self-approval is not permitted for this step.');
        }

        if (! $this->userHasRoleInCompany($actor, $step->role_name, (int) $request->company_id)) {
            throw new AuthorizationException("User does not hold the required role ({$step->role_name}) for this approval step.");
        }

        return $step;
    }

    private function userHasRoleInCompany(User $user, string $roleName, int $companyId): bool
    {
        $belongsToCompany = (int) $user->company_id === $companyId
            || $user->companies()->where('companies.id', $companyId)->exists();

        if (! $belongsToCompany) {
            return false;
        }

        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($companyId);

        try {
            $user->unsetRelation('roles');

            return $user->hasRole($roleName);
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
            $user->unsetRelation('roles');
        }
    }
}
