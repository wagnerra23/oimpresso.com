<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\ContasDaLoja;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\Financeiro\Services\Recursos\Trilha;

/** As rotinas que existem, quais a pessoa vê e a gravação de uma: uma vez por envio, e só o que a prévia mostrou (US-FIN-100). */
final class RotinasDoFinanceiro
{
    /** @var list<class-string<Rotina>> na ordem da tela */
    public const TODAS = [
        Renegociar::class, ImportarPlanilha::class, ReterImposto::class, Reembolso::class, DividirEntreCentros::class, CentrosDeCusto::class,
        ChequeRecebido::class, ChequeDestino::class, Promessa::class, Reajuste::class, ComissaoDoMes::class,
        Orcamento::class, FecharMes::class, ReabrirMes::class, Emprestimo::class, Aplicacao::class, Antecipacao::class,
        DefinirCobrador::class, Alcada::class, DadosBancarios::class, ConfirmarDadosBancarios::class, LoteDePagamentos::class,
        BoletosEmLote::class, TaxasDoCartao::class, ConferirCartao::class, ConciliarCartao::class, RegraDoExtrato::class, ContaEmMoeda::class, AtualizarCambio::class,
        NovoContrato::class, Medicao::class, Protesto::class, Negativar::class, CobrarNoCartao::class, ConvidarEmpresa::class, AceitarConvite::class,
        PausarLembretes::class, ComissaoPorFaixa::class, DevolverPix::class, BoletosRecebidos::class, BancoDeReserva::class, DividirRecebimento::class,
        ExportarContas::class, ChaveDeIntegracao::class, AcessoDoContador::class, AvisoDoDia::class,
        Devedores::class, SaldoPorDia::class, ResultadoRecebido::class, ResultadoPorCentro::class, ProvisaoParaPerda::class, CenarioDeCaixa::class,
        GastoForaDoNormal::class, IndiciosDeFraude::class, DadosDaPessoa::class, TrilhaFinanceira::class, ResultadoDoGrupo::class,
        ResultadoMesAMes::class, AbrirLinhaDoResultado::class, ConferirComContador::class, MesFechadoContraAgora::class, ReguaPorGrupo::class, ReservarConta::class,
    ];

    /** As que só mexem em contas escolhidas na lista, e a lista respeita a loja. As outras somam ou mostram a empresa toda. */
    private const DA_LOJA = [
        Renegociar::class, ReterImposto::class, Reembolso::class, DividirEntreCentros::class, ChequeRecebido::class, Promessa::class, Antecipacao::class,
        LoteDePagamentos::class, BoletosEmLote::class, Protesto::class, Negativar::class, CobrarNoCartao::class,
    ];

    public function __construct(private readonly RecursosDoFinanceiro $recursos, private readonly ContasDaLoja $lojas)
    {
    }

    /** @return array<string, Rotina> nome curto da classe => rotina ligada na empresa, que a pessoa pode abrir e pode fazer */
    public function para(int $biz, User $quem): array
    {
        $ligadas = $this->recursos->daEmpresa($biz);
        $saida = [];
        foreach ($this->lojas->limitada($biz, $quem) ? self::DA_LOJA : self::TODAS as $classe) {
            $r = app($classe);
            if (($ligadas[$r->chave()] ?? false) && self::tem($quem, $r->permissoes()) && ($r->paraFazer() === [] || self::tem($quem, $r->paraFazer()))) {
                $saida[self::nomeCurto($classe)] = $r;
            }
        }

        return $saida;
    }

    /** @param list<string> $permissoes basta uma */
    private static function tem(User $quem, array $permissoes): bool
    {
        return collect($permissoes)->contains(fn (string $p) => $quem->can($p));
    }

    /** @param class-string $classe */
    public static function nomeCurto(string $classe): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', class_basename($classe)));
    }

    /** A marca da prévia: se os números mudarem entre olhar e confirmar, a gravação para. @param array<string, mixed> $previa */
    public static function marca(array $previa): string
    {
        return hash('sha256', (string) json_encode([$previa['linhas'], $previa['resumo']]));
    }

    /** @param array<string, mixed> $d */
    public function fazer(int $biz, string $nome, Rotina $rotina, array $d, string $marca, string $chave, User $quem): string
    {
        return DB::transaction(function () use ($biz, $nome, $rotina, $d, $marca, $chave, $quem): string {
            // A linha da empresa trava dois envios iguais ao mesmo tempo.
            DB::table('business')->where('id', $biz)->lockForUpdate()->value('id');
            $feita = DB::table('fin_rotinas_feitas')->where('business_id', $biz)->where('idempotency_key', $chave)->value('resumo');
            if ($feita !== null) {
                return (string) $feita;
            }
            if (! hash_equals(self::marca($rotina->previa($biz, $d, $quem)), $marca)) {
                throw new \DomainException('Os números mudaram depois da prévia. Confira de novo antes de confirmar.');
            }
            $resumo = mb_substr($rotina->fazer($biz, $d, $quem), 0, 255);
            DB::table('fin_rotinas_feitas')->insert(['business_id' => $biz, 'rotina' => $nome, 'idempotency_key' => $chave, 'resumo' => $resumo,
                'user_id' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);

            app(Trilha::class)->gravar($biz, 'Rotina feita', ['rotina' => $rotina->nome(), 'feito' => $resumo]);

            return $resumo;
        });
    }

    /** @return list<array{resumo: string, quem: string, quando: string}> */
    public function historico(int $biz, string $nome, ?User $quem = null): array
    {
        return DB::table('fin_rotinas_feitas as f')->leftJoin('users as u', 'u.id', '=', 'f.user_id')->where('f.business_id', $biz)->where('f.rotina', $nome)
            ->when($this->lojas->limitada($biz, $quem), fn ($q) => $q->where('f.user_id', $quem?->id))
            ->orderByDesc('f.id')->limit(10)->get(['f.resumo', 'u.first_name', 'f.created_at'])
            ->map(fn ($f) => ['resumo' => (string) $f->resumo, 'quem' => (string) $f->first_name, 'quando' => \Carbon\Carbon::parse($f->created_at)->format('d/m/Y H:i')])->all();
    }
}
