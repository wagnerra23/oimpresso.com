<?php

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\ComunicacaoVisual\Entities\Orcamento;

/**
 * Cliente aceita o orçamento da gráfica pelo link (US-COMVIS-023).
 *
 * Gerar: o operador pede o link de um orçamento salvo (rascunho ou enviado, ainda sem OS). Sai um
 * token aleatório; só o sha256 fica em `comvis_orcamento_aceites`, válido por DIAS_VALIDADE dias.
 * Gerar outro fecha o anterior, e editar o orçamento também (o cliente só decide a versão que viu).
 * O orçamento passa a `enviado`.
 *
 * Decidir (cliente, sem login), uso único:
 *   aceitar → o orçamento vira OS pelo MESMO `OrcamentoViraOs::aprovar` da tela (nenhum valor é
 *             recalculado: a OS leva o total gravado — regra mestre de valor);
 *   ajuste  → o orçamento volta a `rascunho` e o comentário fica no link.
 * Toda decisão guarda o retrato do orçamento (números e itens, nunca custo). O aceite guarda também
 * IP e navegador, como prova de quem aceitou.
 * Recusa (exceção \DomainException, mensagem para o cliente): link desconhecido, vencido ou já
 * usado; orçamento já aprovado, recusado ou expirado; data de validade passada.
 *
 * Tier 0 (ADR 0093): o token resolve a empresa; tudo depois filtra pelo `business_id` do link.
 * Nenhum escopo é desligado: todas as consultas são `DB::table` com `business_id` explícito.
 */
final class AceiteDoOrcamento
{
    public const DIAS_VALIDADE = 7;

    /** Status de orçamento que ainda aceitam link e decisão do cliente. */
    public const ABERTOS = ['rascunho', 'enviado'];

    public function __construct(private readonly OrcamentoViraOs $viraOs) {}

    /**
     * @return array{token: string, expira_em: Carbon}
     * @throws \DomainException orçamento que não pode mais ir ao cliente
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException orçamento de outra empresa ou inexistente
     */
    public function gerar(int $businessId, int $orcamentoId, ?int $userId = null): array
    {
        return DB::transaction(function () use ($businessId, $orcamentoId, $userId) {
            $orc = DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $orcamentoId)
                ->whereNull('deleted_at')->lockForUpdate()->first()
                ?? throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(Orcamento::class, [$orcamentoId]);
            if (! in_array($orc->status, self::ABERTOS, true)) {
                throw new \DomainException("Orçamento {$orc->status} não vai mais ao cliente.");
            }
            if (DB::table('comvis_os')->where('business_id', $businessId)->where('orcamento_id', $orcamentoId)->exists()) {
                throw new \DomainException('Este orçamento já virou OS.');
            }
            app(DuasAprovacoes::class)->conferir($businessId, Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->whereKey($orcamentoId)->firstOrFail()); // US-COMVIS-044

            $agora = now();
            $this->fecharLinksAbertos($businessId, $orcamentoId);

            $token = Str::random(48);
            $expira = $agora->copy()->addDays(self::DIAS_VALIDADE);
            DB::table('comvis_orcamento_aceites')->insert([
                'business_id' => $businessId, 'orcamento_id' => $orcamentoId, 'token_hash' => self::hash($token),
                'expira_em' => $expira, 'created_by' => $userId, 'created_at' => $agora, 'updated_at' => $agora,
            ]);
            if ($orc->status === 'rascunho') {
                DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $orcamentoId)
                    ->update(['status' => 'enviado', 'updated_at' => $agora]);
            }

            return ['token' => $token, 'expira_em' => $expira];
        });
    }

    /**
     * Fecha os links ainda abertos do orçamento (adianta `expira_em`). Quem chama já travou o orçamento.
     *
     * @return int quantos links foram fechados
     */
    public function fecharLinksAbertos(int $businessId, int $orcamentoId): int
    {
        $agora = now();

        return DB::table('comvis_orcamento_aceites')->where('business_id', $businessId)->where('orcamento_id', $orcamentoId)
            ->whereNull('decisao')->where('expira_em', '>', $agora)->update(['expira_em' => $agora, 'updated_at' => $agora]);
    }

    /**
     * O que a página pública mostra: só o que o cliente precisa ver (nunca custo nem margem).
     * Null para token desconhecido. `situacao` diz se o cliente ainda pode decidir.
     *
     * @return array<string, mixed>|null
     */
    public function paraCliente(string $token): ?array
    {
        $link = $this->link($token);
        if ($link === null) {
            return null;
        }
        $biz = (int) $link->business_id;
        $orc = DB::table('comvis_orcamentos')->where('business_id', $biz)->where('id', $link->orcamento_id)->first();
        if ($orc === null) {
            return null;
        }
        // UC-CVACB-04: o conteúdo é o mesmo do PDF (OrcamentoParaCliente), com os acabamentos de cada peça,
        // para a soma das linhas fechar com o total. Aqui só entram a situação e a decisão do link.
        $documento = OrcamentoParaCliente::montar($biz, (int) $orc->id);
        if ($documento === null) {
            return null;
        }

        $aceitaParte = ($orc->os_alterada_id ?? null) === null && count($documento['itens']) > 1
            && app(RecursosDaGrafica::class)->ligado($biz, 'aceite_parcial');
        if ($aceitaParte) { // o cliente marca as peças: a página precisa do id de cada uma
            $ids = DB::table('comvis_orcamento_itens')->where('business_id', $biz)->where('orcamento_id', $orc->id)
                ->orderBy('ordem')->orderBy('id')->pluck('id')->all();
            $documento['itens'] = array_map(fn (array $i, $id) => $i + ['id' => (int) $id], $documento['itens'], $ids);
        }

        return $documento + [
            'situacao' => $this->situacao($link, $orc),
            'decisao'  => $link->decisao,
            'aceita_parte' => $aceitaParte,
            'opcoes' => ($abertas = app(OpcoesDaProposta::class)->abertas($biz, $orc->opcao_grupo === null ? null : (int) $orc->opcao_grupo)),
            'opcao_id' => $abertas === [] ? null : (int) $orc->id,
            'versao' => self::versao($orc, $this->retrato($biz, $orc)),
            'proximos' => $link->decisao === 'aceito' ? $this->proximosPassos($biz, (int) $orc->id) : null,
            'pede_nome' => app(CombinadoComCliente::class)->pedeNome($biz, $orc->contato_id === null ? null : (int) $orc->contato_id),
        ];
    }

    /** O que a OS espera do cliente para começar (UC-CVACEP-14). @return array{arte: bool, sinal: array{pct: float, valor: float}|null}|null null = nada */
    private function proximosPassos(int $biz, int $orcamentoId): ?array
    {
        $os = DB::table('comvis_os')->where('business_id', $biz)->where('orcamento_id', $orcamentoId)->whereNull('deleted_at')->where('status_etapa', 'arte')->value('id');
        $l = $os === null ? null : app(LiberacaoDaOs::class)->daOs($biz, (int) $os);
        if ($l === null || $l['falta'] === []) {
            return null;
        }

        return ['arte' => in_array('arte', $l['falta'], true),
            'sinal' => in_array('sinal', $l['falta'], true) ? ['pct' => $l['sinal']['pct'], 'valor' => round((float) $l['sinal']['exigido'] - (float) $l['sinal']['pago'], 2)] : null];
    }

    /**
     * O cliente quer ver outra opção da mesma proposta (US-COMVIS-067): o link passa a apontar para ela.
     *
     * @throws \DomainException opção que não é desta proposta ou não está mais aberta
     */
    public function trocarOpcao(string $token, int $orcamentoId): void
    {
        $achado = $this->link($token) ?? throw new \DomainException('Este link não existe.');
        DB::transaction(function () use ($achado, $orcamentoId) {
            $biz = (int) $achado->business_id;
            $orc = DB::table('comvis_orcamentos')->where('business_id', $biz)->where('id', $achado->orcamento_id)->lockForUpdate()->first();
            $link = DB::table('comvis_orcamento_aceites')->where('business_id', $biz)->where('id', $achado->id)->lockForUpdate()->first();
            if ($orc === null || $link === null || (int) $link->orcamento_id !== (int) $orc->id || $this->situacao($link, $orc) !== 'aberto' || $orc->opcao_grupo === null
                || ! in_array($orcamentoId, array_column(app(OpcoesDaProposta::class)->abertas($biz, (int) $orc->opcao_grupo), 'id'), true)) {
                throw new \DomainException('Esta opção não está mais disponível.');
            }
            DB::table('comvis_orcamentos')->where('business_id', $biz)->where('id', $orcamentoId)->where('status', 'rascunho')->update(['status' => 'enviado', 'updated_at' => now()]);
            DB::table('comvis_orcamento_aceites')->where('business_id', $biz)->where('id', $link->id)->update(['orcamento_id' => $orcamentoId, 'updated_at' => now()]);
        }, 3);
    }

    /**
     * `$itens` (ids) = o cliente aceitou só essas peças (US-COMVIS-030, função "aceite_parcial" ligada): o resto vira
     * outro orçamento em aberto. `$totalVisto` é o valor que a página mostrou; se não for o do servidor, nada é gravado.
     *
     * `$versao` é a que a página recebeu (UC-CVACEP-15): outra aba pode ter trocado a opção deste mesmo link, e o cliente
     * aprovaria uma proposta olhando outra. Sem ela a resposta é recusada, com ou sem opções (UC-CVACEP-16).
     *
     * @param  list<int>|null  $itens
     * @return array{decisao: string, os_numero: string|null}
     * @throws \DomainException o cliente não pode decidir por este link
     */
    public function decidir(string $token, string $decisao, ?string $comentario = null, ?string $ip = null, ?string $userAgent = null, ?array $itens = null, ?string $totalVisto = null, ?string $quem = null, ?string $versao = null): array
    {
        if (! in_array($decisao, ['aceito', 'ajuste'], true)) {
            throw new \DomainException('Escolha aceitar ou pedir ajuste.');
        }
        $comentario = $comentario === null ? null : trim(mb_substr($comentario, 0, 2000));
        if ($decisao === 'ajuste' && ($comentario === null || $comentario === '')) {
            throw new \DomainException('Conte o que precisa mudar no orçamento.');
        }

        // Lido fora da gravação: dentro dela a primeira leitura tem de ser a trava (ver OsViraVenda::faturarEntrega).
        $achado = $this->link($token);
        if ($achado === null) {
            throw new \DomainException('Este link não existe.');
        }

        return DB::transaction(function () use ($achado, $decisao, $comentario, $ip, $userAgent, $itens, $totalVisto, $quem, $versao) {
            $biz = (int) $achado->business_id;
            // Trava o orçamento antes do link, a mesma ordem de gerar() e da edição: quem edita espera
            // a decisão, ou a decisão vê o link já fechado. Nunca as duas ao mesmo tempo.
            $orc = DB::table('comvis_orcamentos')->where('business_id', $biz)->where('id', $achado->orcamento_id)
                ->lockForUpdate()->first();
            $link = DB::table('comvis_orcamento_aceites')->where('business_id', $biz)->where('id', $achado->id)
                ->lockForUpdate()->first();
            $situacao = $orc === null ? 'indisponivel' : $this->situacao($link, $orc);
            if ($situacao !== 'aberto') {
                throw new \DomainException(match ($situacao) {
                    'decidido' => 'Este link já foi usado.',
                    'vencido'  => 'Este link venceu. Peça um novo à gráfica.',
                    'fora_da_validade' => 'A validade deste orçamento passou. Peça um novo à gráfica.',
                    default    => 'Este orçamento não está mais disponível.',
                });
            }

            $agora = now();
            $retrato = $this->retrato($biz, $orc);
            if ($versao === null) {
                throw new \DomainException('Não deu para confirmar qual orçamento você viu. Confira o que está aparecendo agora e responda de novo.');
            }
            if ((int) $link->orcamento_id !== (int) $orc->id || ! hash_equals(self::versao($orc, $retrato), $versao)) {
                throw new \DomainException('O orçamento desta página mudou. Confira o que está aparecendo agora e responda de novo.');
            }
            $osNumero = null;
            if ($decisao === 'aceito') {
                // US-COMVIS-043: com pessoas autorizadas cadastradas, só o nome de uma delas aprova; fica no retrato.
                app(CombinadoComCliente::class)->conferirQuemAprova($biz, $orc->contato_id === null ? null : (int) $orc->contato_id, $quem);
                $retrato['aprovado_por'] = $quem === null ? null : mb_substr(trim($quem), 0, 120);
                if ($itens !== null) {
                    $retrato['resto_orcamento_id'] = $this->aceitarParte($biz, $orc, $itens, $totalVisto);
                }
                [$os] = $this->viraOs->aprovar($biz, (int) $orc->id, null);
                $osNumero = $os->numero;
            } else {
                DB::table('comvis_orcamentos')->where('business_id', $biz)->where('id', $orc->id)
                    ->update(['status' => 'rascunho', 'updated_at' => $agora]);
            }
            DB::table('comvis_orcamento_aceites')->where('business_id', $biz)->where('id', $link->id)->update([
                'decisao' => $decisao, 'comentario' => $comentario, 'decidido_em' => $agora, 'updated_at' => $agora,
                'retrato_json' => json_encode($retrato, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'ip' => $decisao === 'aceito' ? $ip : null,
                'user_agent' => $decisao === 'aceito' && $userAgent !== null ? mb_substr($userAgent, 0, 500) : null,
            ]);

            return ['decisao' => $decisao, 'os_numero' => $osNumero];
        }, 3);
    }

    /** @param list<int> $itens @return int|null orçamento com o que ficou de fora (null = aceitou tudo) */
    private function aceitarParte(int $biz, object $orc, array $itens, ?string $totalVisto): ?int
    {
        $todos = DB::table('comvis_orcamento_itens')->where('business_id', $biz)->where('orcamento_id', $orc->id)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $itens = array_values(array_unique(array_map('intval', $itens)));
        if (array_diff($todos, $itens) === [] && count($itens) === count($todos)) {
            return null;
        }
        if (! app(RecursosDaGrafica::class)->ligado($biz, 'aceite_parcial') || $orc->os_alterada_id !== null) {
            throw new \DomainException('Este orçamento só pode ser aceito inteiro.');
        }
        $resto = app(VersoesDoOrcamento::class)->separar($biz, (int) $orc->id, $itens);
        $total = (string) DB::table('comvis_orcamentos')->where('business_id', $biz)->where('id', $orc->id)->value('total');
        if ($totalVisto === null || abs((float) $totalVisto - (float) $total) >= 0.005) {
            throw new \DomainException('O valor mudou. Abra o link de novo, confira e aceite.'); // desfaz a separação
        }

        return (int) $resto->id;
    }

    /**
     * Números e itens do orçamento como estavam na decisão. Copia o que está gravado, sem recalcular,
     * e nunca leva custo nem margem.
     *
     * @return array<string, mixed>
     */
    private function retrato(int $biz, object $orc): array
    {
        $itens = DB::table('comvis_orcamento_itens')->where('business_id', $biz)->where('orcamento_id', $orc->id)
            ->orderBy('ordem')->orderBy('id')
            ->get(['descricao', 'largura_m', 'altura_m', 'quantidade', 'area_m2', 'area_cobrada_m2', 'preco_unitario_m2', 'valor_acabamentos', 'subtotal']);

        return [
            'numero'           => $orc->numero,
            'data_emissao'     => $orc->data_emissao,
            'data_validade'    => $orc->data_validade,
            'subtotal'         => $orc->subtotal,
            'desconto'         => $orc->desconto,
            'extras'           => $orc->extras,
            'acabamentos'      => $orc->acabamentos,
            'custo_instalacao' => $orc->custo_instalacao,
            'custo_entrega'    => $orc->custo_entrega,
            'total'            => $orc->total,
            'itens'            => $itens->map(fn ($i) => (array) $i)->all(),
        ];
    }

    /**
     * Impressão do que o cliente está vendo: qual orçamento e com que números e peças. Só o total não serve, porque duas
     * opções podem custar o mesmo.
     *
     * @param  array<string, mixed>  $retrato
     */
    private static function versao(object $orc, array $retrato): string
    {
        return hash('sha256', (string) json_encode([(int) $orc->id, $retrato], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** aberto | decidido | vencido | fora_da_validade | indisponivel */
    private function situacao(object $link, object $orc): string
    {
        if ($link->decisao !== null) {
            return 'decidido';
        }
        if (Carbon::parse($link->expira_em)->lessThanOrEqualTo(now())) {
            return 'vencido';
        }
        if (! in_array($orc->status, self::ABERTOS, true) || ($orc->deleted_at ?? null) !== null) {
            return 'indisponivel';
        }
        if ($orc->data_validade !== null && Carbon::parse($orc->data_validade)->endOfDay()->isPast()) {
            return 'fora_da_validade';
        }

        return 'aberto';
    }

    /**
     * Empresa e orçamento que o token aponta, para o PDF público (UC-CVPDF-02). Null se o token não existe.
     *
     * @return array{business_id: int, orcamento_id: int}|null
     */
    public function alvo(string $token): ?array
    {
        $link = $this->link($token);

        return $link === null ? null : ['business_id' => (int) $link->business_id, 'orcamento_id' => (int) $link->orcamento_id];
    }

    private function link(string $token): ?object
    {
        return DB::table('comvis_orcamento_aceites')->where('token_hash', self::hash($token))->first();
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
