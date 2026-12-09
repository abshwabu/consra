<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SetWebTenantContext
{
    public function __construct(
        private readonly TenantContext $tenantContext
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::hasUser() && $this->tenantContext->getCompanyId() === null) {
            $companyId = Auth::user()?->company_id;
            if ($companyId !== null) {
                $this->tenantContext->setCompanyId((int) $companyId);
            }
        }

        try {
            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }
}
