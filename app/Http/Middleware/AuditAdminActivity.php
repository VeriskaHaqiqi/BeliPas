<?php

namespace App\Http\Middleware;

use App\Models\AdminActivity;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditAdminActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->isMethodSafe() && $response->getStatusCode() < 400 && ! session()->has('errors')) {
            // Never record request bodies, passwords, CSV contents or tokens.
            AdminActivity::create([
                'actor_id' => $request->user()->id,
                'action' => $request->route()->getName(),
                'details' => ['method' => $request->method(), 'changes' => $request->attributes->get('audit_changes'), 'targets' => collect($request->route()->parameters())
                    ->map(fn ($value) => $value instanceof Model ? $value->getKey() : $value)->all()],
            ]);
        }

        return $response;
    }
}
