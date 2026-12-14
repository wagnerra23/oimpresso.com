<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Http\Controllers\DevolucaoVendaController;
use Illuminate\Support\Facades\Auth;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\DevolucaoService;

/**
 * NF-e de devolução na gaveta das ocorrências (ADR 0465; onda 2: uma nota por ocorrência, pela
 * rota POST /vendas/devolucoes/{id}/nfe). O que se prova aqui é o bloco `detalhe.nfe` da gaveta:
 * quando aparece e o que diz (nota emitida, última recusa, motivo, avisos).
 *
 * UCs: resources/js/Pages/SellReturn/Ocorrencias/Index.casos.md (UC-DVOC-10..12). A nota em si
 * (itens, valores, recusas reais) está provada em DevolucaoNfePorOcorrenciaTest.php (UC-DVOC-19..26)
 * e em Modules/NfeBrasil/Tests/Feature/NfeDevolucaoTest.php (UC-NFE-DEV2-*). Aqui o serviço é
 * falso e nada lê o banco.
 */
function dgnUsuario(bool $fiscal): void
{
    Auth::setUser(new class($fiscal) extends \App\User
    {
        public function __construct(private bool $fiscal = true) {}

        public function can($abilities, $arguments = []): bool
        {
            return $this->fiscal && $abilities === 'fiscal.nfe.acoes';
        }
    });
}

/** Chama o método privado que monta o bloco, para a ocorrência 501 do tenant 98. */
function dgnProp(bool $efetivada = true): ?array
{
    $m = new ReflectionMethod(DevolucaoVendaController::class, 'nfeDaOcorrencia');
    $m->setAccessible(true);

    return $m->invoke(app(DevolucaoVendaController::class), 98, 501, $efetivada);
}

function dgnNota(string $status, ?string $motivo = null): NfeEmissao
{
    return (new NfeEmissao())->forceFill([
        'id' => 77, 'numero' => 345, 'serie' => '1', 'status' => $status, 'motivo' => $motivo,
        'chave_44' => $status === 'autorizada' ? str_repeat('4', 44) : null,
    ]);
}

/**
 * @param array{emitida?:?NfeEmissao, recusa?:?NfeEmissao, plano_erro?:?string, avisos?:list<string>} $c
 */
function dgnServico(array $c = []): void
{
    app()->instance(DevolucaoService::class, new class($c) extends DevolucaoService
    {
        public function __construct(private array $c) {}

        public function nfeDaOcorrencia(int $businessId, int $ocorrenciaId): ?NfeEmissao
        {
            return $this->c['emitida'] ?? null;
        }

        public function ultimaRecusaDaOcorrencia(int $businessId, int $ocorrenciaId): ?NfeEmissao
        {
            return $this->c['recusa'] ?? null;
        }

        public function planoDaOcorrencia(int $businessId, int $ocorrenciaId): array
        {
            if (isset($this->c['plano_erro'])) {
                throw new RuntimeException($this->c['plano_erro']);
            }

            return ['origem' => new NfeEmissao(), 'itens' => [1 => 2.0], 'ocorrencia' => (object) ['id' => $ocorrenciaId], 'venda_id' => 900];
        }

        public function situacaoDaVenda(int $businessId, int $vendaId): array
        {
            return ['disponivel' => true, 'motivo' => null, 'modelo' => '55', 'numero' => '987', 'avisos' => $this->c['avisos'] ?? []];
        }
    });
}

function dgnLigada(): void
{
    config(['nfebrasil.devolucao_pela_venda' => true, 'nfebrasil.devolucao_pela_venda_business_ids' => []]);
}

afterEach(function () {
    app()->forgetInstance(DevolucaoService::class);
});

it('UC-DVOC-10 · sem a flag, fora da lista de empresas ou sem permissão fiscal, a seção não aparece', function () {
    dgnServico();

    config(['nfebrasil.devolucao_pela_venda' => false]);
    dgnUsuario(true);
    expect(dgnProp())->toBeNull();

    dgnLigada();
    dgnUsuario(false);
    expect(dgnProp())->toBeNull();

    dgnUsuario(true);
    // Lista de empresas sem a 98 (NFEBRASIL_DEVOLUCAO_PELA_VENDA_BIZ): a seção não aparece.
    config(['nfebrasil.devolucao_pela_venda_business_ids' => [97]]);
    expect(dgnProp())->toBeNull();

    // Controle positivo: flag ligada e permissão → a seção aparece.
    config(['nfebrasil.devolucao_pela_venda_business_ids' => []]);
    expect(dgnProp())->not->toBeNull();
});

it('UC-DVOC-11 · quando a rota recusaria, a seção mostra o motivo (e a última recusa da SEFAZ) sem oferecer o botão', function () {
    dgnLigada();
    dgnUsuario(true);

    // Ainda não recebida: a nota sai no recebimento.
    dgnServico();
    $aguardando = dgnProp(efetivada: false);
    expect($aguardando['disponivel'])->toBeFalse()
        ->and($aguardando['motivo'])->toContain('depois do recebimento');

    // Recebida, mas o plano recusa; a última tentativa rejeitada aparece com o motivo da SEFAZ.
    dgnServico([
        'plano_erro' => 'A venda não tem NF-e (modelo 55) autorizada — não há nota a devolver.',
        'recusa' => dgnNota('rejeitada', 'Rejeicao 321: NF-e de devolucao sem documento referenciado'),
    ]);
    $prop = dgnProp();
    expect($prop['disponivel'])->toBeFalse()
        ->and($prop['motivo'])->toBe('A venda não tem NF-e (modelo 55) autorizada — não há nota a devolver.')
        ->and($prop['emitida'])->toBeNull()
        ->and($prop['recusa']['status'])->toBe('rejeitada')
        ->and($prop['recusa']['motivo'])->toContain('321');
});

it('UC-DVOC-12 · quando dá para emitir, a seção oferece o botão com os avisos; com a nota emitida, mostra a nota', function () {
    dgnLigada();
    dgnUsuario(true);

    dgnServico(['avisos' => ['A nota da venda tem menos de 24 h: se a mercadoria não saiu, cancele a nota em vez de devolver.']]);
    $prop = dgnProp();
    expect($prop['disponivel'])->toBeTrue()
        ->and($prop['motivo'])->toBeNull()
        ->and($prop['avisos'])->toBe(['A nota da venda tem menos de 24 h: se a mercadoria não saiu, cancele a nota em vez de devolver.']);

    dgnServico(['emitida' => dgnNota('autorizada')]);
    $emitida = dgnProp();
    expect($emitida['disponivel'])->toBeFalse()
        ->and($emitida['emitida'])->toBe([
            'id' => 77, 'numero' => '345', 'serie' => '1', 'status' => 'autorizada',
            'chave' => str_repeat('4', 44), 'motivo' => null,
        ])
        ->and($emitida['recusa'])->toBeNull();
});
