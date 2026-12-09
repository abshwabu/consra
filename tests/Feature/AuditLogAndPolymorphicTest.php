<?php

use App\Models\AuditLog;
use App\Models\DummyExpense;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('records audit logs on create, update, soft delete, and restore', function () {
    ['company' => $company, 'user' => $owner] = createCompanyWithUser('Audit Co', 'Owner');

    $this->actingAs($owner);

    app(TenantContext::class)->runAs($company->id, function () use ($owner): void {
        $expense = DummyExpense::create([
            'requested_by' => $owner->id,
            'reference_number' => 'AUD-001',
            'title' => 'Initial Title',
            'amount' => 1000,
            'expense_date' => now()->toDateString(),
        ]);

        $expense->update(['title' => 'Updated Title', 'amount' => 2000]);
        $expense->delete();
        $expense->restore();

        $logs = AuditLog::query()
            ->where('auditable_type', DummyExpense::class)
            ->where('auditable_id', $expense->id)
            ->orderBy('id')
            ->get();

        expect($logs->pluck('event')->all())->toBe(['created', 'updated', 'deleted', 'restored'])
            ->and($logs[0]->user_id)->toBe($owner->id)
            ->and($logs[0]->new_values['title'])->toBe('Initial Title')
            ->and($logs[1]->old_values['title'])->toBe('Initial Title')
            ->and($logs[1]->new_values['title'])->toBe('Updated Title')
            ->and((float) $logs[1]->new_values['amount'])->toBe(2000.0);
    });
});

it('supports polymorphic attachments and comments with soft deletes', function () {
    Storage::fake('public');

    ['company' => $company, 'user' => $owner] = createCompanyWithUser('Poly Co', 'Owner');
    $this->actingAs($owner);

    app(TenantContext::class)->runAs($company->id, function () use ($owner): void {
        $expense = DummyExpense::create([
            'requested_by' => $owner->id,
            'reference_number' => 'PLY-001',
            'title' => 'Rebar Delivery',
            'amount' => 45000,
            'expense_date' => now()->toDateString(),
        ]);

        $attachment = $expense->attachFile(
            UploadedFile::fake()->create('invoice.pdf', 120, 'application/pdf'),
            'invoices'
        );

        $comment = $expense->addComment('Checked delivery note on site.');
        $activity = $expense->logActivity('Submitted for review.');

        expect($expense->attachments()->count())->toBe(1)
            ->and($attachment->original_name)->toBe('invoice.pdf')
            ->and($expense->comments()->count())->toBe(2)
            ->and($activity->type)->toBe('activity');

        $comment->delete();
        expect($expense->comments()->count())->toBe(1)
            ->and($expense->comments()->withTrashed()->count())->toBe(2);
    });
});
