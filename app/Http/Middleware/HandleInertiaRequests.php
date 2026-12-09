<?php

namespace App\Http\Middleware;

use App\Support\Date\EthiopianDate;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $tenantContext = app(TenantContext::class);

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'company_id' => $request->user()->company_id,
                    'roles' => $request->user()->getRoleNames(),
                ] : null,
            ],
            'tenant' => $tenantContext->getCompany()?->only(['id', 'name', 'slug', 'code']),
            'dates' => EthiopianDate::dualDisplay(now()),
        ];
    }
}
