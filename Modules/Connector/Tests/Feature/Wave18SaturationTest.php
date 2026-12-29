<?php

declare(strict_types=1);

use Modules\Connector\Http\Requests\RegisterUserRequest;
use Modules\Connector\Http\Requests\StoreCashRegisterApiRequest;
use Modules\Connector\Http\Requests\StoreContactApiRequest;
use Modules\Connector\Http\Requests\StoreExpenseApiRequest;
use Modules\Connector\Http\Requests\StoreFollowUpRequest;
use Modules\Connector\Http\Requests\StoreLicencaComputadorRequest;
use Modules\Connector\Http\Requests\StoreOauthClientRequest;
use Modules\Connector\Http\Requests\UpdateFollowUpRequest;

uses(Tests\TestCase::class);

/**
 * Wave 18 Connector — regras dos FormRequests.
 *
 * StoreCashRegister, StoreExpense e UpdateContact ainda não são usados por nenhuma rota.
 *
 * NÃO toca DB (light Pest CI-friendly). Cross-tenant MySQL real fica em
 * MultiTenantIsolationTest.php.
 *
 * Tier 0 (ADR 0093): Service NUNCA aceita business_id do input — caller
 * passa após resolver token Passport.
 *
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */

// ------------------------------------------------------------------
// D8 — Dataset recursivo dos FormRequests Connector
// ------------------------------------------------------------------

dataset('connector_form_requests', [
    'RegisterUserRequest'           => [RegisterUserRequest::class],
    'StoreContactApiRequest'        => [StoreContactApiRequest::class],
    'StoreFollowUpRequest'          => [StoreFollowUpRequest::class],
    'StoreLicencaComputadorRequest' => [StoreLicencaComputadorRequest::class],
    'StoreOauthClientRequest'       => [StoreOauthClientRequest::class],
    'UpdateFollowUpRequest'         => [UpdateFollowUpRequest::class],
    'StoreCashRegisterApiRequest'   => [StoreCashRegisterApiRequest::class], // Wave 18 novo
    'StoreExpenseApiRequest'        => [StoreExpenseApiRequest::class],      // Wave 18 novo
    // Wave 18 RETRY (deltas):
    'UpdateContactApiRequest'       => [\Modules\Connector\Http\Requests\UpdateContactApiRequest::class],
]);

it('FormRequest Connector tem rules() método público', function (string $class) {
    expect(class_exists($class))->toBeTrue();
    $req = new $class();
    expect(method_exists($req, 'rules'))->toBeTrue();
    expect($req->rules())->toBeArray();
})->with('connector_form_requests');

it('FormRequest Connector tem authorize() método público', function (string $class) {
    expect(class_exists($class))->toBeTrue();
    expect(method_exists($class, 'authorize'))->toBeTrue();
})->with('connector_form_requests');

// ------------------------------------------------------------------
// D8 — Specific Wave 18 FormRequests
// ------------------------------------------------------------------

it('StoreCashRegisterApiRequest exige location_id', function () {
    $req = new StoreCashRegisterApiRequest();
    $rules = $req->rules();
    expect($rules['location_id'])->toContain('required', 'integer');
});

it('StoreExpenseApiRequest exige transaction_date + total_before_tax + final_total', function () {
    $req = new StoreExpenseApiRequest();
    $rules = $req->rules();
    expect($rules['transaction_date'])->toContain('required', 'date');
    expect($rules['total_before_tax'])->toContain('required', 'numeric');
    expect($rules['final_total'])->toContain('required', 'numeric');
});

it('StoreExpenseApiRequest aceita recur_interval_type whitelist days/months/years', function () {
    $req = new StoreExpenseApiRequest();
    $rules = $req->rules();
    $recurRule = collect($rules['recur_interval_type'])->first(fn ($r) => str_starts_with((string) $r, 'in:'));
    expect($recurRule)->toContain('days', 'months', 'years');
});

// ------------------------------------------------------------------
// Wave 18 RETRY — UpdateContactApiRequest
// ------------------------------------------------------------------

it('UpdateContactApiRequest usa sometimes em first_name/email/type (PATCH parcial)', function () {
    $req = new \Modules\Connector\Http\Requests\UpdateContactApiRequest();
    $rules = $req->rules();
    expect($rules['first_name'])->toContain('sometimes');
    expect($rules['email'])->toContain('sometimes');
    expect($rules['type'])->toContain('sometimes');
});
