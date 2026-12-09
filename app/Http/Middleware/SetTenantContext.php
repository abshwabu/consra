<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetTenantContext
{
    public function __construct(
        private readonly TenantContext $tenantContext
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $requestedCompanyId = $request->header('X-Company-ID');

            if ($requestedCompanyId !== null && is_numeric($requestedCompanyId)) {
                $companyId = (int) $requestedCompanyId;
                $belongs = $user->company_id === $companyId
                    || $user->companies()->where('companies.id', $companyId)->exists();

                if (! $belongs) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You do not have access to the requested company.',
                        'code' => 'TENANT_ACCESS_DENIED',
                    ], 403);
                }

                $this->tenantContext->setCompanyId($companyId);
            } elseif ($user->company_id) {
                $this->tenantContext->setCompanyId((int) $user->company_id);
            }
        }

        try {
            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }
}
