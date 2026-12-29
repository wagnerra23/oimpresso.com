<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Entities\Deal;

/**
 * O negócio de ponta a ponta (US-CRM-100): corrigir, mudar de etapa, perder com motivo, reabrir, transferir.
 *
 * Duas pessoas ao mesmo tempo: toda mudança trava a linha, e a edição confere a `versao` que a tela leu;
 * se outra pessoa salvou antes, nada é gravado e a tela avisa. Tier 0 (ADR 0093): `$businessId` sempre
 * recebido e filtrado; negócio de outra empresa dá 404.
 */
final class NegocioService
{
    public const MOTIVOS = ['preco' => 'Preço', 'concorrente' => 'Fechou com concorrente', 'sem_resposta' => 'Não respondeu mais', 'sem_funcao' => 'Faltou função que precisa',
        'adiou' => 'Adiou a decisão', 'sem_verba' => 'Sem verba', 'fora_do_perfil' => 'Fora do perfil', 'outro' => 'Outro'];

    public const PAPEIS = ['decide' => 'decide', 'usa' => 'usa', 'paga' => 'paga', 'influencia' => 'influencia'];

    public function __construct(
        private readonly FunilDaEmpresa $funil,
        private readonly RecursosDeVendas $recursos,
        private readonly RegrasDeVendas $regras,
        private readonly FechamentoService $fechamento,
    ) {}

    /** @param array<string, mixed> $d titulo, valor_estimado, data_fechamento_prevista, owner_user_id, contact_id, qualificacao, indicado_por_id, valor_confirmado */
    public function editar(int $businessId, int $id, array $d, int $versao, int $userId): Deal
    {
        return DB::transaction(function () use ($businessId, $id, $d, $versao, $userId) {
            $deal = $this->travar($businessId, $id);
            if ($deal->isTerminal()) {
                throw new \DomainException('Negócio fechado não muda. Reabra antes.');
            }
            $this->conferirVersao($deal, $versao);
            foreach (['contact_id', 'indicado_por_id'] as $c) {
                if (! empty($d[$c]) && ! DB::table('contacts')->where('business_id', $businessId)->where('id', $d[$c])->exists()) {
                    throw new \DomainException('Escolha um cliente desta empresa.');
                }
            }
            if (! empty($d['owner_user_id']) && ! DB::table('users')->where('business_id', $businessId)->whereNull('deleted_at')->where('id', $d['owner_user_id'])->exists()) {
                throw new \DomainException('Escolha um responsável desta empresa.');
            }
            $nomes = ['titulo' => 'Título', 'valor_estimado' => 'Valor', 'data_fechamento_prevista' => 'Previsão', 'owner_user_id' => 'Responsável', 'contact_id' => 'Cliente',
                'qualificacao' => 'Perguntas do ramo', 'indicado_por_id' => 'Quem indicou', 'valor_confirmado' => 'Valor confirmado'];
            $antes = [];
            $depois = [];
            foreach (array_intersect_key($d, $nomes) as $campo => $novo) {
                $de = $this->comparavel($deal, $campo);
                $deal->setAttribute($campo, $campo === 'valor_estimado' ? round((float) $novo, 2) : $novo);
                $para = $this->comparavel($deal, $campo);
                if ($de !== $para) {
                    $antes[$campo] = $de;
                    $depois[$campo] = $para;
                }
            }
            if ($antes === []) {
                return $deal;
            }
            $deal->setAttribute('versao', $versao + 1);
            $deal->save();
            $texto = implode(', ', array_map(fn ($c) => $nomes[$c], array_keys($antes)));
            HistoriaDoNegocio::anotar($businessId, $id, 'edicao', 'Corrigido: '.$texto, ['antes' => $antes, 'depois' => $depois], $userId);

            return $deal;
        });
    }

    /** @param array{motivo?: ?string, texto?: ?string, prometido?: ?string} $x */
    public function mover(int $businessId, int $id, string $para, array $x, int $userId): Deal
    {
        return DB::transaction(function () use ($businessId, $id, $para, $x, $userId) {
            $deal = $this->travar($businessId, $id);
            $funilId = $deal->getAttribute('funil_id') !== null ? (int) $deal->getAttribute('funil_id') : null;
            $etapa = $this->funil->etapa($businessId, $funilId, $para) ?? throw new \DomainException('Esta etapa não existe neste funil.');
            if ($deal->stage === $para) {
                return $deal;
            }
            if ($deal->isTerminal()) {
                throw new \DomainException('Negócio ganho ou perdido não muda de etapa. Reabra antes.');
            }
            $motivo = null;
            if ($para === Deal::STAGE_PERDIDO) {
                $motivo = (string) ($x['motivo'] ?? '');
                if (! isset(self::MOTIVOS[$motivo])) {
                    throw new \DomainException('Diga por que o negócio foi perdido.');
                }
                if ($motivo === 'outro' && trim((string) ($x['texto'] ?? '')) === '') {
                    throw new \DomainException('Conte o motivo da perda.');
                }
            } else {
                $this->exigirCampos($businessId, $deal, $funilId, $para);
            }
            $deFechar = $para === Deal::STAGE_GANHO && $this->recursos->ligado($businessId, 'fechamento');
            if ($deFechar) {
                $this->fechamento->conferir($businessId, $deal);
            }
            $this->gravarEtapa($deal, $para, trim((string) ($x['texto'] ?? '')) ?: null, $userId);
            $deal->setAttribute('motivo_perda', $motivo);
            $deal->save();
            $nome = $para === Deal::STAGE_PERDIDO ? 'Perdido: '.self::MOTIVOS[$motivo] : 'Foi para '.$etapa['rotulo'];
            HistoriaDoNegocio::anotar($businessId, $id, 'etapa', trim($nome.'. '.($x['texto'] ?? ''), '. '), ['para' => $para, 'motivo' => $motivo], $userId);
            if ($deFechar) {
                $this->fechamento->fechar($businessId, $deal, (string) ($x['prometido'] ?? ''), $userId);
            }
            if ($etapa['terminal']) {
                TarefasDoNegocio::encerrar($businessId, $id, $para === Deal::STAGE_GANHO);
            }
            $this->regras->aconteceu($businessId, $id, (int) $deal->owner_user_id, $etapa['terminal'] ? $para : 'etapa', $para);

            return $deal;
        });
    }

    /**
     * A proposta foi ao cliente: o negócio que ainda estava antes vai para a etapa Proposta, com o valor da primeira opção.
     * Quem já passou dela não volta, e valor confirmado à mão não muda. Falta campo que a etapa exige, ou o funil não
     * tem a etapa: fica onde está, porque a proposta já foi.
     */
    public function propostaMandada(int $businessId, int $id, float $valor, int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $valor, $userId) {
            $deal = $this->travar($businessId, $id);
            if (! $deal->getAttribute('valor_confirmado') && $valor > 0 && round((float) $deal->valor_estimado, 2) !== round($valor, 2)) {
                $era = (float) $deal->valor_estimado;
                $deal->setAttribute('valor_estimado', round($valor, 2));
                $deal->setAttribute('versao', (int) $deal->getAttribute('versao') + 1);
                $deal->save();
                HistoriaDoNegocio::anotar($businessId, $id, 'edicao', 'Corrigido: valor pela proposta mandada', ['antes' => ['valor_estimado' => $era], 'depois' => ['valor_estimado' => round($valor, 2)]], $userId);
            }
            $ordem = array_column($this->funil->etapas($businessId, $deal->getAttribute('funil_id') !== null ? (int) $deal->getAttribute('funil_id') : null), 'id');
            $aqui = array_search($deal->stage, $ordem, true);
            $proposta = array_search(Deal::STAGE_PROPOSTA, $ordem, true);
            if ($aqui === false || $proposta === false || $aqui >= $proposta) {
                return;
            }
            try {
                $this->mover($businessId, $id, Deal::STAGE_PROPOSTA, [], $userId);
            } catch (\DomainException) {
                // a etapa pede um campo que falta: a pessoa move quando preencher
            }
        });
    }

    /** Engano: o negócio volta para uma etapa aberta e o motivo fica na história. */
    public function reabrir(int $businessId, int $id, string $para, string $motivo, int $userId): Deal
    {
        return DB::transaction(function () use ($businessId, $id, $para, $motivo, $userId) {
            $deal = $this->travar($businessId, $id);
            if (! $deal->isTerminal()) {
                throw new \DomainException('Este negócio já está em aberto.');
            }
            if (mb_strlen(trim($motivo)) < 3) {
                throw new \DomainException('Diga por que está reabrindo.');
            }
            $funilId = $deal->getAttribute('funil_id') !== null ? (int) $deal->getAttribute('funil_id') : null;
            $etapa = $this->funil->etapa($businessId, $funilId, $para);
            if ($etapa === null || $etapa['terminal']) {
                throw new \DomainException('Escolha a etapa em que o negócio volta.');
            }
            if ($deal->stage === Deal::STAGE_GANHO) {
                $this->fechamento->desfazer($businessId, $id, $userId);
            }
            $era = $deal->stage;
            $this->gravarEtapa($deal, $para, $motivo, $userId);
            $deal->setAttribute('motivo_perda', null);
            $deal->save();
            HistoriaDoNegocio::anotar($businessId, $id, 'reaberto', 'Reaberto: '.trim($motivo), ['de' => $era, 'para' => $para], $userId);

            return $deal;
        });
    }

    /**
     * Passa para outro responsável: um negócio, uma seleção ou tudo o que está em aberto de quem saiu.
     *
     * @param  list<int>|null  $ids  nulo = todos os abertos do `$de`
     */
    public function transferir(int $businessId, ?array $ids, ?int $de, int $para, ?array $donos, int $userId): int
    {
        if (! DB::table('users')->where('business_id', $businessId)->whereNull('deleted_at')->where('id', $para)->exists()) {
            throw new \DomainException('Escolha um responsável desta empresa.');
        }

        return DB::transaction(function () use ($businessId, $ids, $de, $para, $donos, $userId) {
            // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
            $lista = Deal::query()->withoutGlobalScopes()->where('business_id', $businessId)->whereNull('deleted_at')->whereNotIn('stage', ['ganho', 'perdido'])
                ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))->when($de !== null, fn ($q) => $q->where('owner_user_id', $de))
                ->when($donos !== null, fn ($q) => $q->whereIn('owner_user_id', $donos ?: [0]))
                ->where('owner_user_id', '!=', $para)->lockForUpdate()->get();
            foreach ($lista as $deal) {
                $era = (int) $deal->owner_user_id;
                $deal->owner_user_id = $para;
                $deal->setAttribute('versao', (int) $deal->getAttribute('versao') + 1);
                $deal->save();
                DB::table('crm_negocio_tarefas')->where('business_id', $businessId)->where('deal_id', $deal->id)->whereNull('feita_em')->where('responsavel_id', $era)->update(['responsavel_id' => $para, 'updated_at' => now()]);
                HistoriaDoNegocio::anotar($businessId, (int) $deal->id, 'responsavel', 'Mudou de responsável', ['de' => $era, 'para' => $para], $userId);
            }

            return $lista->count();
        });
    }

    /**
     * Mudança de etapa em massa: cada negócio passa pelas mesmas regras; o que não pode fica e volta na lista.
     *
     * @param  list<int>  $ids
     * @return array{feitos: int, recusados: array<int, string>}
     */
    public function moverVarios(int $businessId, array $ids, string $para, array $x, ?array $donos, int $userId): array
    {
        $r = ['feitos' => 0, 'recusados' => []];
        $meus = $this->permitidos($businessId, $ids, $donos);
        foreach ($meus as $id) {
            try {
                $this->mover($businessId, $id, $para, $x, $userId);
                $r['feitos']++;
            } catch (\DomainException $e) {
                $r['recusados'][$id] = $e->getMessage();
            }
        }

        return $r;
    }

    /** @return list<int> */
    private function permitidos(int $businessId, array $ids, ?array $donos): array
    {
        return DB::table('crm_deals')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('id', array_map('intval', $ids) ?: [0])
            ->when($donos !== null, fn ($q) => $q->whereIn('owner_user_id', $donos ?: [0]))->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /** @return list<array{id: int, nome: string, papel: string, email: string|null, telefone: string|null}> */
    public function pessoas(int $businessId, int $dealId): array
    {
        return DB::table('crm_negocio_pessoas')->where('business_id', $businessId)->where('deal_id', $dealId)->orderBy('id')->get()
            ->map(fn ($p) => ['id' => (int) $p->id, 'nome' => (string) $p->nome, 'papel' => (string) $p->papel, 'email' => $p->email, 'telefone' => $p->telefone])->all();
    }

    /** @param list<array{nome: string, papel: string, email?: ?string, telefone?: ?string}> $pessoas */
    public function definirPessoas(int $businessId, int $dealId, array $pessoas, int $versao, int $userId): void
    {
        DB::transaction(function () use ($businessId, $dealId, $pessoas, $versao, $userId) {
            $deal = $this->travar($businessId, $dealId);
            $this->conferirVersao($deal, $versao);
            $nomes = fn (array $l): string => implode(', ', array_map(fn ($p) => trim($p['nome']).' ('.self::PAPEIS[$p['papel']].')', $l)) ?: 'ninguém';
            $antes = $nomes($this->pessoas($businessId, $dealId));
            DB::table('crm_negocio_pessoas')->where('business_id', $businessId)->where('deal_id', $dealId)->delete();
            foreach ($pessoas as $p) {
                DB::table('crm_negocio_pessoas')->insert(['business_id' => $businessId, 'deal_id' => $dealId, 'nome' => mb_substr(trim($p['nome']), 0, 120), 'papel' => $p['papel'],
                    'email' => $p['email'] ?? null, 'telefone' => $p['telefone'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            }
            $deal->setAttribute('versao', $versao + 1);
            $deal->save();
            HistoriaDoNegocio::anotar($businessId, $dealId, 'pessoas', 'Pessoas da negociação atualizadas ('.count($pessoas).')', ['antes' => ['Pessoas' => $antes], 'depois' => ['Pessoas' => $nomes($pessoas)]], $userId);
        });
    }

    /** O que a pessoa quer deixar escrito no negócio: a conversa, o combinado, o que notou. Vale também para o fechado. */
    public function comentar(int $businessId, int $id, string $texto, int $userId): void
    {
        if (trim($texto) === '') {
            throw new \DomainException('Escreva a anotação.');
        }
        abort_unless(DB::table('crm_deals')->where('business_id', $businessId)->whereNull('deleted_at')->where('id', $id)->exists(), 404);
        HistoriaDoNegocio::anotar($businessId, $id, 'nota', trim($texto), null, $userId);
    }

    private function conferirVersao(Deal $deal, int $versao): void
    {
        if ((int) $deal->getAttribute('versao') !== $versao) {
            throw new \DomainException('Outra pessoa mudou este negócio enquanto você editava. Atualize a tela e confira antes de salvar.');
        }
    }

    private function travar(int $businessId, int $id): Deal
    {
        // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
        $deal = Deal::query()->withoutGlobalScopes()->where('business_id', $businessId)->whereNull('deleted_at')->where('id', $id)->lockForUpdate()->first();
        abort_if($deal === null, 404);

        return $deal;
    }

    private function gravarEtapa(Deal $deal, string $para, ?string $razao, int $userId): void
    {
        $meta = $deal->metadata ?? [];
        $meta['transitions'][] = ['from' => $deal->stage, 'to' => $para, 'razao' => $razao, 'at' => now()->toIso8601String(), 'user_id' => $userId, 'no_historico' => true,
            'desde' => $deal->getAttribute('etapa_desde') !== null ? Carbon::parse($deal->getAttribute('etapa_desde'))->toIso8601String() : null];
        $deal->metadata = $meta;
        $deal->stage = $para;
        $deal->setAttribute('etapa_desde', now());
        $deal->setAttribute('fechado_em', in_array($para, [Deal::STAGE_GANHO, Deal::STAGE_PERDIDO], true) ? now() : null);
        $deal->setAttribute('versao', (int) $deal->getAttribute('versao') + 1);
    }

    /** Os campos que a etapa atual e as que ela pula pedem antes de avançar. Voltar de etapa não pede nada. */
    private function exigirCampos(int $businessId, Deal $deal, ?int $funilId, string $para): void
    {
        $etapas = $this->funil->etapas($businessId, $funilId);
        $ordem = array_column($etapas, 'id');
        $de = (int) array_search($deal->stage, $ordem, true);
        $ate = (int) array_search($para, $ordem, true);
        $faltam = [];
        for ($i = $de + 1; $i <= $ate; $i++) {
            foreach ($etapas[$i]['obrigatorios'] as $campo) {
                $tem = match ($campo) {
                    'valor_estimado' => (float) $deal->valor_estimado > 0,
                    'qualificacao' => array_filter((array) $deal->getAttribute('qualificacao')) !== [],
                    'pessoa_decide' => DB::table('crm_negocio_pessoas')->where('business_id', $businessId)->where('deal_id', $deal->id)->where('papel', 'decide')->exists(),
                    default => ! empty($deal->getAttribute($campo)),
                };
                if (! $tem) {
                    $faltam[$campo] = FunilDaEmpresa::CAMPOS[$campo];
                }
            }
        }
        if ($faltam !== []) {
            throw new \DomainException('Antes de avançar, preencha: '.implode(', ', $faltam).'.');
        }
    }

    private function comparavel(Deal $deal, string $campo): mixed
    {
        $v = $deal->getAttribute($campo);

        return match (true) {
            $v === null || $v === '' => null,
            $campo === 'valor_estimado' => round((float) $v, 2),
            $campo === 'data_fechamento_prevista' => Carbon::parse($v)->toDateString(),
            in_array($campo, ['owner_user_id', 'contact_id', 'indicado_por_id'], true) => (int) $v,
            $campo === 'valor_confirmado' => (bool) $v,
            default => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v,
        };
    }
}
