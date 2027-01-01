<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Peso;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Resultado;
use Modules\Forja\Entities\Motor\Sinal;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Coletores\FaturamentoColetor;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\Fontes\FonteDeTarefas;
use Modules\Forja\Services\Motor\Memoria\CedoDemais;
use Modules\Forja\Services\Motor\Memoria\MemoriaDoDono;

/**
 * Um ciclo do motor para UMA empresa (ADR 0496), sobre todas as fontes do catálogo:
 * 1. expira propostas velhas; 2. mede as tarefas maduras de cada fonte e ajusta pesos;
 * 3. cada fonte lê seus sinais e propõe; 4. regras de conflito; 5. chance pelo peso,
 * nota, controle e aviso; 6. grava sinais e tarefas.
 *
 * Regras de casa:
 * - `business_id` vem do chamador e entra em TODA consulta (CLI não tem sessão).
 * - Idempotente por dia e por ação: rodar de novo não duplica nem mexe em decisão.
 * - Uma fonte quebrada não derruba as outras (registra e segue).
 * - Não envia nada a ninguém. Só propõe; o dono decide na tela (ou a regra de envio dele,
 *   aplicada depois, no executor: ADR 0498).
 * - Respeita as regras do dono: cliente com "não cobrar" fica fora das ações de cobrança, e
 *   quem foi recusado com "já falei com ele" fica fora daquela ação por 14 dias.
 */
final class CicloDoMotor
{
    public const OBJETIVOS = ['caixa', 'vendas', 'entrega', 'margem', 'fiscal'];

    public function __construct(
        private readonly RegistroDeFontes $fontes,
        private readonly FaturamentoColetor $faturamento,
        private readonly OsAtrasadaBloqueio $bloqueio,
        private readonly RegrasDoDono $regrasDoDono,
    ) {}

    /**
     * @param  list<string>|null  $soAcoes  limita às ações dadas (ciclo de eventos a cada 15 min)
     * @return array<string, mixed>
     */
    public function rodar(int $businessId, CarbonImmutable $hoje, ?array $soAcoes = null): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no ciclo do motor.');
        }

        $hoje = $hoje->startOfDay();
        $cfg = (array) config('projectmgmt.motor', []);
        $resumo = ['business_id' => $businessId, 'ciclo_data' => $hoje->toDateString(), 'ligado' => true, 'expiradas' => 0, 'medidas' => 0, 'candidatas' => 0, 'criadas' => 0, 'bloqueadas' => 0, 'ja_abertas' => 0, 'conflitos' => 0, 'limiar' => 0.0, 'inadimplencia' => 0.0, 'desvio' => [], 'por_objetivo' => [], 'erros' => []];

        $politica = Politica::query()->where('business_id', $businessId)->first();
        if ($politica !== null && ! $politica->ligado) {
            $resumo['ligado'] = false;

            return $resumo;
        }

        $fontes = array_values(array_filter(
            $this->fontes->todas(),
            fn (FonteDeTarefas $f) => $this->objetivoLigado($politica, $f->objetivo()) && ($soAcoes === null || in_array($f->acaoTipo(), $soAcoes, true)),
        ));

        if ($soAcoes === null) {
            $resumo['expiradas'] = $this->expirar($businessId, $hoje, (int) ($cfg['expira_dias'] ?? 7));
            $resumo['medidas'] = $this->medirResultados($businessId, $hoje, $fontes, $resumo['erros']);
        }

        $fat30 = $this->faturamento->ultimos30Dias($businessId, $hoje);
        $ctx = new ContextoDoCiclo($businessId, $hoje, $cfg, $politica, $fat30, $this->bloqueio->clientesBloqueados($businessId, $hoje));
        $ctx->registrarSinal('caixa', 'faturamento_30d', 'empresa', $fat30);

        $candidatas = [];
        foreach ($fontes as $fonte) {
            try {
                foreach ($fonte->candidatas($ctx) as $c) {
                    if ($c->acaoTipo !== $fonte->acaoTipo()) {
                        continue; // fonte só propõe a própria ação
                    }
                    $candidatas[] = $c;
                }
            } catch (\Throwable $e) {
                $resumo['erros'][] = $fonte->acaoTipo().': '.$e->getMessage();
                Log::warning('[forja-motor] fonte falhou', ['business_id' => $businessId, 'acao' => $fonte->acaoTipo(), 'erro' => $e->getMessage()]);
            }
        }

        // ── regras do dono: "não cobrar" e "já falei com ele" ─────────────
        // As fontes de cobrança não propõem a quem o dono disse para não cobrar; quem o dono
        // recusou com "já falei com ele" fica sem aquela ação pelos dias do silêncio.
        $silencio = $this->regrasDoDono->silenciados($businessId, $hoje);
        $candidatas = array_values(array_filter($candidatas, function (Candidata $c) use ($silencio, $ctx): bool {
            $cliente = (int) ($c->explicacao['cliente_id'] ?? 0);
            if ($cliente <= 0) {
                return true;
            }
            if (in_array($c->acaoTipo, RegrasDoDono::ACOES_DE_COBRANCA, true) && isset($silencio['nao_cobrar'][$cliente])) {
                $ctx->anotar('nao_cobrar');

                return false;
            }
            if (isset($silencio['ja_falei'][$c->acaoTipo.'|'.$cliente])) {
                $ctx->anotar('ja_falei');

                return false;
            }

            return true;
        }));

        // ── memória do dono (onda C): "já falei com ele" e "cedo demais" ────
        // "Já falei" vale para tudo que manda algo à pessoa (cliente, fornecedor, funcionário,
        // parceiro); o cartão segurado fica anotado no item da memória, que é o motivo que o dono vê.
        // "Cedo demais": o mesmo cartão espera a próxima faixa de atraso.
        $memoria = app(MemoriaDoDono::class);
        $emSilencio = $memoria->pessoasEmSilencio($businessId, $hoje);
        $adiados = app(CedoDemais::class)->adiados($businessId, $hoje);
        $candidatas = array_values(array_filter($candidatas, function (Candidata $c) use ($emSilencio, $adiados, $memoria, $businessId, $hoje, $ctx): bool {
            if ($emSilencio !== [] && MemoriaDoDono::falaComPessoa($c->acaoTipo)) {
                $pessoa = MemoriaDoDono::pessoaDoCartao($c->acaoTipo, $c->explicacao);
                $chave = $pessoa !== null ? MemoriaDoDono::chavePessoa($pessoa['tipo'], $pessoa['id']) : null;
                if ($chave !== null && isset($emSilencio[$chave])) {
                    $ctx->anotar('ja_falei');
                    $memoria->anotarSegurado($businessId, $emSilencio[$chave]['id'], $c->acaoTipo, $c->titulo, $hoje);

                    return false;
                }
            }
            if (($adiados[$c->acaoTipo.'|'.$c->chave] ?? null) === $c->acaoChave) {
                $ctx->anotar('cedo_demais');

                return false;
            }

            return true;
        }));

        // ── sinais da empresa e limiar ─────────────────────────────────────
        $inadimplencia = (float) ($ctx->sinal('inadimplencia_total')['valor'] ?? 0.0);
        $limiar = Regras::limiar($fat30, (float) ($cfg['limiar_minimo'] ?? 2000), (float) ($cfg['limiar_percent'] ?? 0.03), $politica?->limiar_aviso);
        $desvio = Regras::desvioHistorico($inadimplencia, $this->historicoSemanal($businessId, $hoje, 'inadimplencia_total'));
        $ctx->completarSinal('inadimplencia_total', 'empresa', ['desvio' => $desvio]);
        $this->gravarSinais($businessId, $hoje, $ctx->sinais());

        $resumo['bloqueadas'] = $ctx->contador('bloqueadas');
        $resumo['limiar'] = $limiar;
        $resumo['inadimplencia'] = $inadimplencia;
        $resumo['desvio'] = $desvio;

        // ── deduplicação e conflitos ───────────────────────────────────────
        $abertas = $this->chavesAbertas($businessId, $hoje, $cfg);
        $filtradas = [];
        foreach ($candidatas as $c) {
            $aberta = $abertas[$c->acaoTipo.'|'.$c->chave] ?? null;
            // Controle de outro dia não segura quem saiu do sorteio: o dono nunca viu aquele caso.
            if ($aberta !== null && ! ($aberta === Tarefa::CONTROLE && $c->semControle)) {
                $resumo['ja_abertas']++;
                $this->contarDiasDeNovo($businessId, $c);

                continue;
            }
            $filtradas[$c->acaoTipo.'|'.$c->chave] = $c; // mesma ação e chave no mesmo ciclo = uma só
        }
        [$filtradas, $caidas] = Regras::resolverConflitos(array_values($filtradas), (array) ($cfg['conflitos'] ?? []));
        $resumo['conflitos'] = count($caidas);
        $resumo['candidatas'] = count($filtradas);

        // ── chance pelo peso, nota, controle, aviso ────────────────────────
        $pesos = Peso::query()->where('business_id', $businessId)->get()->keyBy('acao_chave');
        // Prior entre empresas: só somas por ação (sem empresa), com ≥ N empresas (ADR 0496 item 5).
        $globais = PesosEntreEmpresas::globais();
        $kGlobal = (int) ($cfg['pesos_globais_peso'] ?? 4);
        $controle = (int) ($cfg['controle_percent'] ?? 10);
        // "Cedo demais" do dono tira uma fatia da chance daquele tipo naquela faixa, com piso. Fica
        // por cima da medição (Peso e Resultado não mudam) e não mexe no sorteio do controle.
        $cedoDemais = app(CedoDemais::class)->contagem($businessId, $hoje);
        $janelas = [];
        foreach ($fontes as $f) {
            $janelas[$f->acaoTipo()] = $f->janelaDias();
        }
        $expira = (int) ($cfg['expira_dias'] ?? 7);
        $repete = (int) ($cfg['janela_resultado_dias'] ?? 14); // quando o controle volta a ser sorteado
        foreach ($filtradas as $c) {
            $peso = $pesos->get($c->acaoChave);
            $s = (int) ($peso?->sucessos ?? 0);
            $t = (int) ($peso?->tentativas ?? 0);
            $g = $globais[$c->acaoChave] ?? null;
            $c->chance = ChanceComPrior::chance($s, $t, $g['sucessos'] ?? null, $g['tentativas'] ?? null, $kGlobal);
            if (isset($cedoDemais[$c->acaoChave])) {
                $fator = CedoDemais::fator($cedoDemais[$c->acaoChave]);
                $c->explicacao['cedo_demais'] = ['recusas' => $cedoDemais[$c->acaoChave], 'fator' => $fator, 'chance_medida' => round($c->chance, 4)];
                $c->chance = round($c->chance * $fator, 4);
            }
            $c->pontuacao = Regras::pontuacao($c->rsEmJogo, $c->chance, $c->urgencia, $c->minutosDono, $c->risco);
            $c->grupo = $c->semControle ? Tarefa::GRUPO_TRATADO : Regras::grupo($businessId, $c->acaoTipo === 'cobrar_cliente' ? $c->chave : $c->acaoTipo.'|'.$c->chave, $controle);
            // Entrou no sorteio: conta contra o controle, aprovado ou não. Janela menor que a validade da
            // proposta fica fora, senão o caso seria medido antes de o dono decidir.
            $janela = $janelas[$c->acaoTipo] ?? 0;
            if ($controle > 0 && ! $c->semControle && $janela >= $expira) {
                $c->explicacao[CasosComparaveis::MARCA] = max($janela, $repete);
            }
            $c->explicacao['historico'] = ['sucessos' => $s, 'tentativas' => $t];
            $c->explicacao['fonte_chance'] = ChanceComPrior::fonte($t, $g['sucessos'] ?? null, $g['tentativas'] ?? null, $kGlobal);
            $c->explicacao['conta'] = sprintf('R$ %.2f × chance %.2f × urgência %.1f ÷ %d min × (1 − risco %.2f) = %.2f', $c->rsEmJogo, $c->chance, $c->urgencia, $c->minutosDono, $c->risco, $c->pontuacao);
        }
        $ordenadas = Regras::ordenar($filtradas);
        $imediatosHoje = Tarefa::query()->where('business_id', $businessId)->whereDate('ciclo_data', $hoje->toDateString())->where('aviso', 'imediato')->count();
        $resumoHoje = Tarefa::query()->where('business_id', $businessId)->whereDate('ciclo_data', $hoje->toDateString())->where('aviso', 'resumo')->count();
        $maxImediatos = (int) ($politica?->max_imediatos_dia ?? $cfg['max_imediatos_dia'] ?? 2);
        Regras::classificarAvisos($ordenadas, $limiar, $imediatosHoje, $maxImediatos, max(0, (int) ($cfg['top_resumo'] ?? 3) - $resumoHoje));

        DB::transaction(function () use ($ordenadas, $businessId, $hoje, $limiar, &$resumo): void {
            foreach ($ordenadas as $c) {
                $c->explicacao['limiar_aviso'] = $limiar;
                Tarefa::query()->create([
                    'business_id'  => $businessId,
                    'ciclo_data'   => $hoje->toDateString(),
                    'objetivo'     => $c->objetivo,
                    'acao_tipo'    => $c->acaoTipo,
                    'acao_chave'   => $c->acaoChave,
                    'chave'        => $c->chave,
                    'titulo'       => $c->titulo,
                    'explicacao'   => $c->explicacao,
                    'rs_em_jogo'   => $c->rsEmJogo,
                    'chance'       => $c->chance,
                    'urgencia'     => $c->urgencia,
                    'minutos_dono' => $c->minutosDono,
                    'risco'        => $c->risco,
                    'pontuacao'    => $c->pontuacao,
                    'grupo'        => $c->grupo,
                    'aviso'        => $c->aviso,
                    'status'       => $c->grupo === Tarefa::GRUPO_CONTROLE ? Tarefa::CONTROLE : Tarefa::PROPOSTA,
                ]);
                $resumo['criadas']++;
                $resumo['por_objetivo'][$c->objetivo] = ($resumo['por_objetivo'][$c->objetivo] ?? 0) + 1;
            }
        });

        return $resumo;
    }

    private function objetivoLigado(?Politica $politica, string $objetivo): bool
    {
        $ligados = $politica?->objetivos;
        if (! is_array($ligados) || $ligados === []) {
            $ligados = (array) config('projectmgmt.motor.objetivos_ligados', self::OBJETIVOS);
        }

        return in_array($objetivo, $ligados, true);
    }

    private function expirar(int $businessId, CarbonImmutable $hoje, int $dias): int
    {
        return Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->whereDate('ciclo_data', '<=', $hoje->subDays($dias)->toDateString())
            ->update(['status' => Tarefa::EXPIRADA, 'decidida_em' => now()]);
    }

    /**
     * Chaves que já têm tarefa viva por ação: proposta, aprovada ou controle dentro da
     * janela, ou parqueada há menos de `expira_dias`. Evita propor duas vezes a mesma coisa.
     *
     * @return array<string, string> acao|chave => `controle` (só caso de controle de outro dia) ou `viva`
     */
    private function chavesAbertas(int $businessId, CarbonImmutable $hoje, array $cfg): array
    {
        $janela = (int) ($cfg['janela_resultado_dias'] ?? 14);
        $expira = (int) ($cfg['expira_dias'] ?? 7);

        $vivas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where(function ($q) use ($hoje, $janela, $expira): void {
                $q->whereDate('ciclo_data', $hoje->toDateString())
                    ->orWhere(function ($q) use ($hoje, $janela): void {
                        $q->whereIn('status', [Tarefa::PROPOSTA, Tarefa::APROVADA, Tarefa::CONTROLE])
                            ->whereDate('ciclo_data', '>', $hoje->subDays($janela)->toDateString());
                    })->orWhere(function ($q) use ($hoje, $expira): void {
                        $q->where('status', Tarefa::PARQUEADA)
                            ->whereDate('ciclo_data', '>', $hoje->subDays($expira)->toDateString());
                    });
            })
            ->get(['acao_tipo', 'chave', 'status', 'ciclo_data']);

        $saida = [];
        foreach ($vivas as $v) {
            $chave = $v->acao_tipo.'|'.$v->chave;
            $soControle = $v->status === Tarefa::CONTROLE && $v->ciclo_data->toDateString() !== $hoje->toDateString();
            if (! $soControle) {
                $saida[$chave] = 'viva';
            } else {
                $saida[$chave] ??= Tarefa::CONTROLE;
            }
        }

        return $saida;
    }

    /**
     * O cartão que ainda espera o dono diz há quantos dias, contados quando nasceu: "atrasada há 1 dia" seguia
     * assim uma semana depois. Refaz só o número de dias; se qualquer outra coisa do título mudou, fica o de antes,
     * porque a mensagem do cartão foi montada com ele.
     */
    private function contarDiasDeNovo(int $businessId, Candidata $c): void
    {
        $semDias = static fn (string $t): string => (string) preg_replace('/\bhá \d+ dias?\b/u', 'há N dias', $t);
        $tarefa = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('acao_tipo', $c->acaoTipo)
            ->where('chave', $c->chave)
            ->latest('id')
            ->first(['id', 'titulo', 'explicacao']);
        if ($tarefa === null || (string) $tarefa->titulo === $c->titulo || $semDias((string) $tarefa->titulo) !== $semDias($c->titulo)) {
            return;
        }
        $dias = array_filter($c->explicacao, static fn ($v, $k): bool => str_starts_with((string) $k, 'dias_') && is_int($v), ARRAY_FILTER_USE_BOTH);
        $tarefa->update(['titulo' => $c->titulo, 'explicacao' => array_merge((array) $tarefa->explicacao, $dias)]);
    }

    /**
     * Mede o que rendeu no fim da janela de cada fonte e ajusta os pesos
     * (só tratado + aprovado + proposto pelo motor conta para o peso). O caso sorteado que o dono não
     * aprovou também é medido, fora do peso: sem ele a comparação com o controle fica só com os escolhidos.
     *
     * @param  list<FonteDeTarefas>  $fontes
     * @param  list<string>  $erros
     */
    private function medirResultados(int $businessId, CarbonImmutable $hoje, array $fontes, array &$erros): int
    {
        $n = 0;
        foreach ($fontes as $fonte) {
            $maduras = Tarefa::query()
                ->where('business_id', $businessId)
                ->where('acao_tipo', $fonte->acaoTipo())
                ->where(function ($q): void {
                    $q->whereIn('status', [Tarefa::APROVADA, Tarefa::CONTROLE])
                        ->orWhereNotNull('explicacao->'.CasosComparaveis::MARCA);
                })
                ->whereDate('ciclo_data', '<=', $hoje->subDays($fonte->janelaDias())->toDateString())
                ->whereNotIn('id', Resultado::query()->where('business_id', $businessId)->select('tarefa_id'))
                ->orderBy('id')
                ->get();

            foreach ($maduras as $t) {
                try {
                    $m = $fonte->medir($businessId, $t, $hoje);
                } catch (\Throwable $e) {
                    $erros[] = 'medir '.$fonte->acaoTipo().': '.$e->getMessage();

                    continue;
                }
                if ($m === null) {
                    continue;
                }
                $conta = self::contaParaPeso($t);

                DB::transaction(function () use ($t, $businessId, $hoje, $m, $conta): void {
                    Resultado::query()->create([
                        'business_id'      => $businessId,
                        'tarefa_id'        => $t->id,
                        'acao_chave'       => $t->acao_chave,
                        'grupo'            => $t->grupo,
                        'contou_para_peso' => $conta,
                        'sucesso'          => (bool) $m['sucesso'],
                        'rs_em_jogo'       => $t->rs_em_jogo,
                        'rs_recuperado'    => round((float) $m['rs_recuperado'], 2),
                        'medido_em'        => $hoje->toDateString(),
                        'dados'            => $m['dados'],
                    ]);
                    if ($conta) {
                        $peso = Peso::query()->firstOrCreate(
                            ['business_id' => $businessId, 'acao_chave' => $t->acao_chave],
                            ['sucessos' => 0, 'tentativas' => 0],
                        );
                        Peso::query()->where('business_id', $businessId)->whereKey($peso->getKey())->update([
                            'tentativas' => DB::raw('tentativas + 1'),
                            'sucessos'   => DB::raw('sucessos + '.($m['sucesso'] ? 1 : 0)),
                        ]);
                    }
                });
                $n++;
            }
        }

        return $n;
    }

    /**
     * Só conta para o peso (aprendizado e comparação com o controle) o caso que o MOTOR propôs,
     * do grupo tratado, aprovado pelo dono. Cobrança pedida pelo dono na conversa
     * (`pedido_do_dono`) não conta: não foi o motor que escolheu o caso, e ela pode ter vindo
     * do grupo de controle.
     */
    public static function contaParaPeso(Tarefa $t): bool
    {
        return $t->grupo === Tarefa::GRUPO_TRATADO
            && $t->status === Tarefa::APROVADA
            && (($t->explicacao['pedido_do_dono'] ?? false) !== true);
    }

    /** @return list<float> um ponto por semana, 8 semanas para trás, mesmo dia da semana */
    private function historicoSemanal(int $businessId, CarbonImmutable $hoje, string $tipo): array
    {
        $datas = [];
        for ($i = 1; $i <= 8; $i++) {
            $datas[] = $hoje->subWeeks($i)->toDateString();
        }

        return Sinal::query()
            ->where('business_id', $businessId)
            ->where('tipo', $tipo)
            ->where('chave', 'empresa')
            ->whereIn(DB::raw('DATE(ciclo_data)'), $datas)
            ->pluck('valor')
            ->map(fn ($v) => (float) $v)
            ->values()
            ->all();
    }

    /** @param  list<array{objetivo: string, tipo: string, chave: string, valor: float, dados: array<string, mixed>}>  $sinais */
    private function gravarSinais(int $businessId, CarbonImmutable $hoje, array $sinais): void
    {
        foreach ($sinais as $s) {
            $existente = Sinal::query()->where('business_id', $businessId)->whereDate('ciclo_data', $hoje->toDateString())->where('tipo', $s['tipo'])->where('chave', $s['chave'])->first();
            if ($existente !== null) {
                $existente->update(['valor' => $s['valor'], 'dados' => $s['dados']]);

                continue;
            }
            Sinal::query()->create(['business_id' => $businessId, 'ciclo_data' => $hoje->toDateString(), 'objetivo' => $s['objetivo'], 'tipo' => $s['tipo'], 'chave' => $s['chave'], 'valor' => $s['valor'], 'dados' => $s['dados']]);
        }
    }
}
