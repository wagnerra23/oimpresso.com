<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Modules\Crm\Entities\Campaign;
use Modules\Crm\Entities\Proposal;
use Modules\Crm\Http\Requests\MassDestroyCallLogRequest;
use Modules\Crm\Policies\CampaignPolicy;
use Modules\Crm\Policies\ProposalPolicy;

uses(Tests\TestCase::class);

/**
 * Hardening de segurança do Crm (Wave 15 D8), medido por comportamento.
 *
 * Cenários:
 *   3. Policies Proposal/Campaign resolvidas pelo Gate
 *   4-6. Policy nega cross-tenant (98 × 99) e permite o mesmo tenant
 *   7. Cada rota sensível tem throttle (anti-abuso)
 *   8-10. MassDestroyCallLogRequest normaliza os ids e corta em 500 (anti-DoS)
 *
 * Os cenários 1-2 antigos (class_exists, is_subclass_of, hasMethod) saíram em 2026-12-22:
 * conferiam só que a classe e o método existiam (auditoria Crm, T-02).
 *
 * Tenant 98 × 99 (ADR 0358). NUNCA biz=4. Sem banco: os models não são gravados.
 *
 * @see Modules/Crm/Policies
 */

const CRM_SEC_BIZ = 98;
const CRM_SEC_BIZ_FICTICIO = 99;

it('cenario 3: ProposalPolicy + CampaignPolicy registradas em Gate', function () {
    // Forca boot do CrmServiceProvider — Gate::policy executado em registerPolicies().
    $proposalPolicy = Gate::getPolicyFor(Proposal::class);
    $campaignPolicy = Gate::getPolicyFor(Campaign::class);

    expect($proposalPolicy)->toBeInstanceOf(ProposalPolicy::class);
    expect($campaignPolicy)->toBeInstanceOf(CampaignPolicy::class);
});

it('cenario 4: Policy nega acesso cross-tenant (user do 98 vs proposal do 99)', function () {
    $policy = new ProposalPolicy();

    // Usuario do 98
    $userBiz1 = new App\User();
    $userBiz1->id = 1;
    $userBiz1->business_id = CRM_SEC_BIZ;

    // Proposal do 99 (outro tenant)
    $proposalBiz99 = new Proposal();
    $proposalBiz99->id = 1;
    $proposalBiz99->business_id = CRM_SEC_BIZ_FICTICIO;
    $proposalBiz99->sent_by = 1;

    expect($policy->view($userBiz1, $proposalBiz99))->toBeFalse('Cross-tenant view DEVE ser negado');
    expect($policy->update($userBiz1, $proposalBiz99))->toBeFalse('Cross-tenant update DEVE ser negado');
    expect($policy->delete($userBiz1, $proposalBiz99))->toBeFalse('Cross-tenant delete DEVE ser negado');
});

it('cenario 5: Policy permite acesso same-tenant (user do 98 + proposal do 98, dono)', function () {
    $policy = new ProposalPolicy();

    $user = new App\User();
    $user->id = 42;
    $user->business_id = CRM_SEC_BIZ;

    $proposal = new Proposal();
    $proposal->id = 1;
    $proposal->business_id = CRM_SEC_BIZ;
    $proposal->sent_by = 42; // mesmo user

    expect($policy->view($user, $proposal))->toBeTrue('Same-tenant view DEVE ser permitido');
    expect($policy->update($user, $proposal))->toBeTrue('Same-tenant update (owner) DEVE ser permitido');
});

it('cenario 6: CampaignPolicy nega cross-tenant + permite same-tenant', function () {
    $policy = new CampaignPolicy();

    $user = new App\User();
    $user->id = 7;
    $user->business_id = CRM_SEC_BIZ;

    $sameBiz = new Campaign();
    $sameBiz->id = 1;
    $sameBiz->business_id = CRM_SEC_BIZ;
    $sameBiz->created_by = 7;

    $crossBiz = new Campaign();
    $crossBiz->id = 2;
    $crossBiz->business_id = CRM_SEC_BIZ_FICTICIO;
    $crossBiz->created_by = 7;

    expect($policy->view($user, $sameBiz))->toBeTrue('Same-tenant Campaign view permitido');
    expect($policy->view($user, $crossBiz))->toBeFalse('Cross-tenant Campaign view NEGADO');
    expect($policy->delete($user, $sameBiz))->toBeTrue('Owner same-tenant delete permitido');
    expect($policy->delete($user, $crossBiz))->toBeFalse('Cross-tenant delete NEGADO');
});

it('cenario 7: cada rota sensivel tem middleware throttle aplicado', function () {
    // Cada rota, não "pelo menos uma": a versão anterior passava com 2 das 3 sem throttle.
    $sensiveis = [
        'POST crm/install',
        'POST crm/mass-delete-call-log',
        'GET crm/send-proposal',
    ];

    foreach ($sensiveis as $alvo) {
        [$metodo, $uri] = explode(' ', $alvo);
        $rota = collect(Route::getRoutes())->first(fn ($r) => $r->uri() === $uri && in_array($metodo, $r->methods(), true));
        expect($rota)->not->toBeNull("rota {$alvo} não registrada");
        $throttle = collect($rota->gatherMiddleware())->filter(fn ($m) => str_starts_with((string) $m, 'throttle:'))->values()->all();
        expect($throttle)->not->toBe([], "rota {$alvo} sem throttle");
    }
});

it('cenario 8: MassDestroyCallLogRequest::ids() normaliza CSV legacy e impoe cap anti-DoS', function () {
    $request = new MassDestroyCallLogRequest();
    $request->merge(['selected_rows' => '10,20,abc,0,-5,30']);

    $ids = $request->ids();

    expect($ids)->toBe([10, 20, 30]); // filtra invalidos, mantem inteiros >0
});

it('cenario 9: MassDestroyCallLogRequest::ids() aceita array nativo', function () {
    $request = new MassDestroyCallLogRequest();
    $request->merge(['selected_rows' => [1, 2, 3, '4']]);

    expect($request->ids())->toBe([1, 2, 3, 4]);
});

it('cenario 10: MassDestroyCallLogRequest::ids() cap 500 (anti-DoS)', function () {
    $request = new MassDestroyCallLogRequest();
    $bigList = range(1, 1000);
    $request->merge(['selected_rows' => $bigList]);

    expect(count($request->ids()))->toBe(500);
});
