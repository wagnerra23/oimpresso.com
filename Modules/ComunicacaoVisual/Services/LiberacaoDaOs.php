<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * A OS só vai para a produção com a arte aprovada e o sinal pago (US-COMVIS-082), com a função "liberar_producao" ligada.
 *
 *   arte   alguém registra quem do cliente aprovou; pedido de alteração ou arquivo trocado pede nova aprovação. Sem arquivo
 *          na OS, só com a confirmação escrita de como foi aprovada; arquivo com aviso grave, só com a pessoa ciente
 *   sinal  % do valor da OS: o do cliente (`contacts.sinal_minimo_pct`), senão o da função. 0 dispensa. Pago = os
 *          recebimentos da OS, então só se exige com a função "saldo_da_os" ligada
 *   prazo  enquanto falta um dos dois a OS fica parada sozinha; quando os dois chegam ela volta e o prazo prometido, o da
 *          OS e o de cada peça, anda os mesmos dias. Ninguém precisa lembrar de parar nem de voltar
 *
 * Arquivo aprovado que sai, ou alteração pedida, com a OS já em produção: a aprovação cai e a máquina não começa peça nova
 * até o cliente aprovar de novo. O prazo não para, porque a OS segue na produção.
 *
 * O serviço de um chamado (US-COMVIS-069) não tem arte, e com prazo correndo também não espera o sinal; o do mês conferido
 * pelo cliente já foi feito. Vale para a OS na etapa Arte; OS que já estava em produção quando a função foi ligada segue como está.
 * REGRA MESTRE de valor: só compara, em centavos inteiros. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class LiberacaoDaOs
{
    public const RECURSO = 'liberar_producao';

    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly EsperaDoCliente $espera) {}

    /** @return array{arte: array{em: string, por: string}|null, de_novo: bool, sem_arte: bool, sinal: array{pct: float, exigido: string, pago: string}|null, falta: list<string>}|null null = função desligada */
    public function daOs(int $businessId, int $osId): ?array
    {
        if (! $this->recursos->ligado($businessId, self::RECURSO)) {
            return null;
        }
        $os = $this->os($businessId, $osId);
        [$pct, $exigido, $pago] = $this->sinal($businessId, $os);

        return ['arte' => $os->arte_aprovada_em === null ? null : ['em' => $os->arte_aprovada_em->toDateString(), 'por' => (string) $os->arte_aprovada_por],
            'de_novo' => $this->aprovarDeNovo($businessId, $os),
            'sem_arte' => $this->servico($businessId, $os) !== null,
            'sinal' => $exigido <= 0 ? null : ['pct' => $pct, 'exigido' => self::reais($exigido), 'pago' => self::reais($pago)],
            'falta' => $this->falta($businessId, $os)];
    }

    /** @return list<string> 'arte' e/ou 'sinal'; vazio com a função desligada ou tudo certo */
    public function falta(int $businessId, Os $os): array
    {
        if (! $this->recursos->ligado($businessId, self::RECURSO)) {
            return [];
        }
        [, $exigido, $pago] = $this->sinal($businessId, $os);

        return array_values(array_filter([$os->arte_aprovada_em === null && $this->servico($businessId, $os) === null ? 'arte' : null, $pago < $exigido ? 'sinal' : null]));
    }

    /** Por que esta OS não pode ir para a produção agora; null = pode. */
    public function oQueSegura(int $businessId, Os $os): ?string
    {
        $falta = array_map(fn (string $f) => mb_strtolower(EsperaDoCliente::MOTIVOS[$f]), $this->falta($businessId, $os));

        return $falta === [] ? null : "A ".NumeroDaOs::com($os->numero)." ainda não pode ir para a produção: ".implode(' e ', $falta).'.';
    }

    /**
     * Por que a máquina não pode começar esta OS agora; null = pode. Na etapa Arte vale o que falta para produzir; em
     * qualquer etapa, a OS que alguém parou por arte ou sinal espera voltar. A que já produzia antes de ligar segue.
     */
    public function seguraImpressao(int $businessId, Os $os): ?string
    {
        $naArte = $os->status_etapa === 'arte' && $this->recursos->ligado($businessId, self::RECURSO);
        if ($naArte) {
            return $this->oQueSegura($businessId, $os);
        }
        if ($this->aprovarDeNovo($businessId, $os)) {
            return 'A arte da '.NumeroDaOs::com($os->numero).' mudou depois de aprovada. Registre a nova aprovação do cliente antes de imprimir.';
        }
        if ($os->parada_desde === null || ! in_array($os->parada_motivo, ['arte', 'sinal'], true) || ! $this->recursos->ligado($businessId, 'espera_cliente')) {
            return null;
        }

        return "A ".NumeroDaOs::com($os->numero)." está parada: ".mb_strtolower(EsperaDoCliente::MOTIVOS[$os->parada_motivo]).'. Toque em "Voltar a produzir" antes de imprimir.';
    }

    /**
     * @param  string|null  $fora  como foi aprovada sem arquivo na OS ("viu impresso na loja")
     * @param  bool  $ciente  viu os avisos graves dos arquivos e aprova assim mesmo
     */
    public function aprovarArte(int $businessId, int $osId, string $quem, ?int $userId, ?string $fora = null, bool $ciente = false): Os
    {
        $quem = trim($quem);
        $fora = rtrim(trim((string) $fora), '. ');
        if ($quem === '') {
            throw new \DomainException('Diga quem do cliente aprovou a arte.');
        }

        return DB::transaction(function () use ($businessId, $osId, $quem, $userId, $fora, $ciente) {
            $os = $this->comArteAberta($businessId, $osId);
            $arquivos = app(ArquivosDaOs::class);
            $tem = $arquivos->nomes($businessId, $osId) !== [];
            if (! $tem && $fora === '') {
                throw new \DomainException('Anexe a arte em Arquivos. Se ela foi aprovada fora do sistema, escreva como.');
            }
            $graves = $arquivos->avisosGraves($businessId, $osId);
            if ($graves !== [] && ! $ciente) {
                throw new \DomainException('A arte tem '.(count($graves) === 1 ? '1 aviso' : count($graves).' avisos').': '.implode(' ', $graves).' Confirme que é para aprovar assim mesmo.');
            }
            $os->forceFill(['arte_aprovada_em' => now(), 'arte_aprovada_por' => mb_substr($quem, 0, 120)])->save();
            $this->anotar($os, 'arte_aprovada', "Por {$quem}.".($tem ? '' : " Aprovada fora do sistema: {$fora}.").($graves === [] ? '' : ' Aprovada com aviso: '.implode(' ', $graves)), $userId);

            return $this->acompanhar($businessId, $osId, $userId);
        });
    }

    /** O cliente mudou de ideia, ou a arte foi trocada: precisa aprovar de novo. */
    public function reabrirArte(int $businessId, int $osId, ?int $userId, string $porque = 'A arte precisa de nova aprovação'): Os
    {
        return DB::transaction(function () use ($businessId, $osId, $userId, $porque) {
            $os = $this->comArteAberta($businessId, $osId);
            if ($os->arte_aprovada_em === null) {
                throw new \DomainException('A arte desta OS ainda não foi aprovada.');
            }
            $os->forceFill(['arte_aprovada_em' => null, 'arte_aprovada_por' => null])->save();
            $this->anotar($os, 'arte_reaberta', $porque, $userId);

            return $this->acompanhar($businessId, $osId, $userId);
        });
    }

    /**
     * Para ou faz voltar a OS conforme o que falta. Chamado quando ela nasce, quando a arte é aprovada e quando entra ou
     * sai um pagamento. Não mexe na OS que alguém parou por outro motivo.
     */
    public function acompanhar(int $businessId, int $osId, ?int $userId): Os
    {
        $os = $this->os($businessId, $osId);
        if ($os->status_etapa !== 'arte' || ! $this->recursos->ligado($businessId, self::RECURSO)) {
            return $os;
        }
        $falta = $this->falta($businessId, $os);
        if ($falta !== [] && $os->parada_desde === null) {
            return $this->espera->parar($businessId, $osId, $falta[0], $userId);
        }
        if (! in_array($os->parada_motivo, ['arte', 'sinal'], true)) {
            return $os;
        }
        if ($falta === []) {
            return $this->espera->retomar($businessId, $osId, $userId);
        }
        if (! in_array($os->parada_motivo, $falta, true)) { // chegou um dos dois: a espera é a mesma, muda o que falta
            $os->forceFill(['parada_motivo' => $falta[0]])->save();
        }

        return $os;
    }

    /** % que o cliente paga antes de produzir: o do cadastro dele, senão o da função. 0 = sem sinal. É o que o orçamento diz ao cliente. */
    public function pctDoSinal(int $businessId, ?int $contatoId): float
    {
        if (! $this->recursos->ligado($businessId, self::RECURSO) || ! $this->recursos->ligado($businessId, 'saldo_da_os')) {
            return 0.0;
        }
        $doCliente = $contatoId === null ? null : DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)->value('sinal_minimo_pct');

        return max(0.0, min(100.0, (float) ($doCliente ?? $this->recursos->config($businessId, self::RECURSO)['sinal_pct'] ?? 0)));
    }

    /** @return array{0: float, 1: int, 2: int} percentual, exigido e pago em centavos */
    private function sinal(int $businessId, Os $os): array
    {
        if (! $this->recursos->ligado($businessId, 'saldo_da_os')) {
            return [0.0, 0, 0];
        }
        if (in_array($this->servico($businessId, $os), ['urgente', 'feito'], true)) {
            return [0.0, 0, 0];
        }
        $contato = $os->orcamento_id === null ? null : DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $os->orcamento_id)->value('contato_id');
        $pct = $this->pctDoSinal($businessId, $contato === null ? null : (int) $contato);
        $valor = (int) round((float) $os->valor_total * 100);
        $pago = (int) round((float) DB::table('comvis_recebimentos')->where('business_id', $businessId)->where('os_id', $os->id)->whereNull('desfeito_em')->sum('valor') * 100);

        return [$pct, (int) round($valor * $pct / 100, 0, PHP_ROUND_HALF_UP), $pago];
    }

    /**
     * A OS é serviço de manutenção, sem arte: 'urgente' = chamado com prazo, 'chamado' = sem prazo, 'feito' = mês do contrato
     * já conferido pelo cliente. Null = pedido comum. Segue o pedido mudado até o orçamento que nasceu do chamado.
     */
    private function servico(int $businessId, Os $os): ?string
    {
        for ($orc = $os->orcamento_id, $voltas = 0; $orc !== null && $voltas < 10; $voltas++) {
            $chamado = DB::table('comvis_chamados')->where('business_id', $businessId)->where('orcamento_id', $orc)->first(['prazo_em']);
            if ($chamado !== null) {
                return $chamado->prazo_em === null ? 'chamado' : 'urgente';
            }
            if (DB::table('comvis_medicoes')->where('business_id', $businessId)->where('orcamento_id', $orc)->exists()) {
                return 'feito';
            }
            $orc = DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $orc)->where('os_alterada_id', $os->id)->value('origem_id');
        }

        return null;
    }

    /** Com a OS já em produção a aprovação caiu: vale até alguém registrar a nova. */
    private function aprovarDeNovo(int $businessId, Os $os): bool
    {
        return $os->status_etapa === 'producao' && $os->arte_aprovada_em === null && $this->recursos->ligado($businessId, self::RECURSO)
            && DB::table('comvis_os_mudancas')->where('business_id', $businessId)->where('os_id', $os->id)->whereIn('tipo', ['arte_aprovada', 'arte_reaberta'])->orderByDesc('id')->value('tipo') === 'arte_reaberta';
    }

    /** Na etapa Arte; na produção, só para desfazer a aprovação que existe ou registrar a que falta de novo. */
    private function comArteAberta(int $businessId, int $osId): Os
    {
        $os = $this->os($businessId, $osId, true);
        if ($os->status_etapa !== 'arte' && ! ($os->status_etapa === 'producao' && ($os->arte_aprovada_em !== null || $this->aprovarDeNovo($businessId, $os)))) {
            throw new \DomainException("A ".NumeroDaOs::com($os->numero)." já saiu da etapa Arte.");
        }

        return $os;
    }

    private function os(int $businessId, int $osId, bool $travar = false): Os
    {
        $q = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId);

        return ($travar ? $q->lockForUpdate() : $q)->first() ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
    }

    private function anotar(Os $os, string $tipo, string $motivo, ?int $userId): void
    {
        MudancaDaOs::create(['business_id' => (int) $os->business_id, 'os_id' => (int) $os->id, 'tipo' => $tipo, 'responsavel' => 'cliente', 'motivo' => mb_substr($motivo, 0, 500), 'valor_cobrar' => 0, 'user_id' => $userId]);
    }

    private static function reais(int $c): string
    {
        return sprintf('%d.%02d', intdiv($c, 100), $c % 100);
    }
}
