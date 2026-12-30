<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Acesso\ContasDaPessoa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Clinica\Entities\Consulta;
use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Contracts\RecebeTituloDaOrigem;
use Modules\Financeiro\Dto\NovoTituloAReceber;

/**
 * Convênio: tabela de preço, guia com autorização, lote, retorno, glosa e recurso.
 *
 * O arquivo do lote sai no padrão TISS ({@see LoteTiss}); quem envia à operadora é a clínica. O dinheiro
 * só entra no Financeiro quando a operadora diz quanto liberou: o que foi glosado não vira conta a
 * receber até o recurso ser aceito.
 */
final class ConveniosDaClinica
{
    public const ORIGEM_LOTE = 'clinica_lote';

    public const ORIGEM_RECURSO = 'clinica_recurso';

    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly RepassesDaClinica $repasses) {}

    /** @param  array{nome: string, registro_ans: string, codigo_prestador: string, cnes?: ?string, prazo_pagamento_dias?: int, exige_autorizacao?: bool}  $d */
    public function cadastrar(int $businessId, array $d, ?int $id = null): int
    {
        if (! preg_match('/^\d{6}$/', $d['registro_ans'])) {
            throw new DomainException('O registro da ANS tem 6 números. Ele está na carteirinha do convênio.');
        }
        if (! empty($d['cnes']) && ! preg_match('/^\d{7}$/', $d['cnes'])) {
            throw new DomainException('O CNES tem 7 números. Sem CNES, deixe em branco.');
        }
        $dados = ['nome' => trim($d['nome']), 'registro_ans' => $d['registro_ans'], 'codigo_prestador' => trim($d['codigo_prestador']), 'cnes' => $d['cnes'] ?? null ?: '9999999',
            'prazo_pagamento_dias' => (int) ($d['prazo_pagamento_dias'] ?? 30), 'exige_autorizacao' => (bool) ($d['exige_autorizacao'] ?? true), 'updated_at' => now()];
        if (DB::table('clinica_convenios')->where('business_id', $businessId)->where('registro_ans', $d['registro_ans'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            throw new DomainException('Este convênio já está cadastrado.');
        }
        if ($id !== null) {
            DB::table('clinica_convenios')->where('business_id', $businessId)->where('id', $id)->update($dados);

            return $id;
        }

        return (int) DB::table('clinica_convenios')->insertGetId($dados + ['business_id' => $businessId, 'created_at' => now()]);
    }

    public function definirPreco(int $businessId, int $convenioId, int $servicoId, string $codigoTuss, float $valor): void
    {
        $this->convenio($businessId, $convenioId);
        if (! DB::table('clinica_servicos')->where('business_id', $businessId)->where('id', $servicoId)->exists()) {
            throw new DomainException('Escolha um serviço da lista.');
        }
        if (! preg_match('/^\d{8,10}$/', $codigoTuss) || $valor <= 0) {
            throw new DomainException('Informe o código TUSS (8 números) e o valor da tabela do convênio.');
        }
        DB::table('clinica_convenio_precos')->updateOrInsert(['convenio_id' => $convenioId, 'servico_id' => $servicoId],
            ['business_id' => $businessId, 'codigo_tuss' => $codigoTuss, 'valor' => round($valor, 2), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Abre a guia da consulta com o preço da tabela de hoje. Uma guia por consulta. */
    public function abrirGuia(int $businessId, int $consultaId, string $carteira, ?string $autorizacao = null): int
    {
        $this->funcoes->exigir($businessId, 'clinica', 'convenios');

        return DB::transaction(function () use ($businessId, $consultaId, $carteira, $autorizacao) {
            /** @var Consulta $c */
            $c = Consulta::query()->where('business_id', $businessId)->lockForUpdate()->findOrFail($consultaId);
            if ($c->convenio_id === null) {
                throw new DomainException('Esta consulta é particular. Marque com o convênio para abrir a guia.');
            }
            if ($c->situacao !== Consulta::MARCADA) {
                throw new DomainException('A guia se abre antes de encerrar a consulta.');
            }
            if (! preg_match('/^[0-9A-Za-z]{4,20}$/', $carteira)) {
                throw new DomainException('Informe o número da carteira do convênio, só letras e números.');
            }
            $preco = DB::table('clinica_convenio_precos')->where('business_id', $businessId)->where('convenio_id', $c->convenio_id)->where('servico_id', $c->servico_id)->first()
                ?? throw new DomainException('O convênio não tem preço para este serviço. Preencha a tabela primeiro.');
            DB::table('clinica_convenios')->where('id', $c->convenio_id)->lockForUpdate()->value('id');
            if (DB::table('clinica_guias')->where('business_id', $businessId)->where('consulta_id', $consultaId)->exists()) {
                throw new DomainException('Esta consulta já tem guia.');
            }
            $numero = 1 + (int) DB::table('clinica_guias')->where('business_id', $businessId)->where('convenio_id', $c->convenio_id)->max('numero');

            return (int) DB::table('clinica_guias')->insertGetId(['business_id' => $businessId, 'consulta_id' => $consultaId, 'convenio_id' => $c->convenio_id, 'numero' => $numero,
                'carteira' => Crypt::encryptString($carteira), 'autorizacao' => $autorizacao ?: null, 'autorizada_em' => $autorizacao ? now()->toDateString() : null,
                'situacao' => $autorizacao ? 'autorizada' : 'aberta', 'codigo_tuss' => $preco->codigo_tuss, 'valor' => $preco->valor, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    public function autorizar(int $businessId, int $guiaId, string $senha): void
    {
        if (trim($senha) === '' || mb_strlen($senha) > 20) {
            throw new DomainException('Informe o número da autorização que o convênio deu.');
        }
        $n = DB::table('clinica_guias')->where('business_id', $businessId)->where('id', $guiaId)->whereNull('lote_id')
            ->update(['autorizacao' => trim($senha), 'autorizada_em' => now()->toDateString(), 'situacao' => 'autorizada', 'updated_at' => now()]);
        if ($n === 0) {
            throw new DomainException('Esta guia já foi enviada e não muda mais.');
        }
    }

    /** Fecha o lote com as guias atendidas que ainda não foram. @return array{id: int, numero: int, guias: int, valor: float} */
    public function fecharLote(int $businessId, int $autorId, int $convenioId, LoteTiss $tiss): array
    {
        $this->funcoes->exigir($businessId, 'clinica', 'convenios');

        return DB::transaction(function () use ($businessId, $autorId, $convenioId, $tiss) {
            $conv = $this->convenio($businessId, $convenioId, true);
            $guias = DB::table('clinica_guias as g')->join('clinica_consultas as c', 'c.id', '=', 'g.consulta_id')->join('contacts as p', 'p.id', '=', 'c.contact_id')
                ->leftJoin('users as u', 'u.id', '=', 'c.profissional_user_id')
                ->where('g.business_id', $businessId)->where('g.convenio_id', $convenioId)->whereNull('g.lote_id')->where('c.situacao', Consulta::ATENDIDA)
                ->orderBy('g.numero')->limit(100)->lockForUpdate()
                ->get(['g.*', 'c.inicio', 'c.profissional_user_id', 'p.name as paciente', 'u.first_name', 'u.last_name']);
            if ($guias->isEmpty()) {
                throw new DomainException('Não há guia atendida esperando envio neste convênio.');
            }
            $numero = 1 + (int) DB::table('clinica_lotes')->where('business_id', $businessId)->where('convenio_id', $convenioId)->max('numero');
            $arquivo = $tiss->montar($conv, $numero, $guias->map(fn ($g) => (array) $g + ['carteira_aberta' => Crypt::decryptString($g->carteira)])->all(), $businessId);
            $centavos = $guias->sum(fn ($g) => (int) round(((float) $g->valor) * 100));
            $id = (int) DB::table('clinica_lotes')->insertGetId(['business_id' => $businessId, 'convenio_id' => $convenioId, 'numero' => $numero, 'xml' => Crypt::encryptString($arquivo['xml']),
                'hash' => $arquivo['hash'], 'valor' => $centavos / 100, 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('clinica_guias')->whereIn('id', $guias->pluck('id'))->update(['lote_id' => $id, 'situacao' => 'enviada', 'updated_at' => now()]);

            return ['id' => $id, 'numero' => $numero, 'guias' => $guias->count(), 'valor' => $centavos / 100];
        });
    }

    /**
     * Retorno do convênio: quanto foi pago em cada guia do lote e por que o resto foi glosado. O que foi
     * liberado vira uma conta a receber do lote. Repetir o mesmo retorno não muda nada.
     *
     * @param  array<int, array{pago: float, codigo?: ?string, motivo?: ?string}>  $porNumero  número da guia → resultado
     * @return array{pago: float, glosado: float, sem_resposta: list<int>, desconhecidas: list<int>, repetido: bool}
     */
    public function retorno(int $businessId, int $autorId, int $loteId, array $porNumero): array
    {
        return DB::transaction(function () use ($businessId, $autorId, $loteId, $porNumero) {
            $lote = DB::table('clinica_lotes')->where('business_id', $businessId)->where('id', $loteId)->lockForUpdate()->first() ?? throw new DomainException('Lote não encontrado.');
            $guias = DB::table('clinica_guias')->where('business_id', $businessId)->where('lote_id', $loteId)->orderBy('numero')->lockForUpdate()->get();
            if ($lote->retorno_em !== null) {
                return ['pago' => (float) $lote->valor_pago, 'glosado' => round((float) $guias->sum('valor_glosado'), 2), 'sem_resposta' => [], 'desconhecidas' => [], 'repetido' => true];
            }
            $sem = $guias->pluck('numero')->map(fn ($n) => (int) $n)->diff(array_keys($porNumero))->values()->all();
            $desconhecidas = array_values(array_diff(array_keys($porNumero), $guias->pluck('numero')->map(fn ($n) => (int) $n)->all()));
            if ($sem !== [] || $desconhecidas !== []) {
                // Retorno que não fecha com o lote não grava nada: a clínica confere antes.
                return ['pago' => 0.0, 'glosado' => 0.0, 'sem_resposta' => $sem, 'desconhecidas' => $desconhecidas, 'repetido' => false];
            }
            $pagoTotal = 0;
            $glosadoTotal = 0;
            foreach ($guias as $g) {
                $r = $porNumero[(int) $g->numero];
                $valor = (int) round(((float) $g->valor) * 100);
                $pago = (int) round($r['pago'] * 100);
                if ($pago < 0 || $pago > $valor) {
                    throw new DomainException("Guia {$g->numero}: o valor pago passa do valor da guia.");
                }
                $glosa = $valor - $pago;
                if ($glosa > 0 && trim((string) ($r['motivo'] ?? '')) === '') {
                    throw new DomainException("Guia {$g->numero}: informe o motivo da glosa.");
                }
                DB::table('clinica_guias')->where('id', $g->id)->update(['valor_pago' => $pago / 100, 'valor_glosado' => $glosa / 100, 'situacao' => $glosa > 0 ? 'glosada' : 'paga',
                    'glosa_codigo' => $glosa > 0 ? ($r['codigo'] ?? null) : null, 'glosa_motivo' => $glosa > 0 ? mb_substr(trim((string) $r['motivo']), 0, 191) : null, 'updated_at' => now()]);
                $pagoTotal += $pago;
                $glosadoTotal += $glosa;
            }
            DB::table('clinica_lotes')->where('id', $loteId)->update(['retorno_em' => now(), 'valor_pago' => $pagoTotal / 100, 'updated_at' => now()]);
            if ($pagoTotal > 0) {
                $conv = $this->convenio($businessId, (int) $lote->convenio_id);
                $this->titulo($businessId, self::ORIGEM_LOTE, $loteId, $pagoTotal / 100, "{$conv->nome} · lote {$lote->numero}", $autorId, (int) $conv->prazo_pagamento_dias);
            }

            return ['pago' => $pagoTotal / 100, 'glosado' => $glosadoTotal / 100, 'sem_resposta' => [], 'desconhecidas' => [], 'repetido' => false];
        });
    }

    /** O depósito do convênio caiu: baixa a conta do lote e calcula o repasse de cada guia paga. */
    public function receberLote(int $businessId, User $autor, int $loteId, string $meio = 'transferencia'): float
    {
        return DB::transaction(function () use ($businessId, $autor, $loteId, $meio) {
            $r = app(RecebeTituloDaOrigem::class)->receberDaOrigem($businessId, self::ORIGEM_LOTE, $loteId, null, $meio, (int) $autor->id, 'lote:'.$loteId, null, null, 'Pagamento do convênio');
            if (! $r['repetido']) {
                foreach (DB::table('clinica_guias')->where('business_id', $businessId)->where('lote_id', $loteId)->where('valor_pago', '>', 0)->pluck('consulta_id') as $consulta) {
                    $this->repasses->daConsulta($businessId, (int) $consulta);
                }
            }

            return $r['recebido'];
        });
    }

    public function recorrer(int $businessId, int $autorId, int $guiaId, string $texto): void
    {
        if (mb_strlen(trim($texto)) < 20) {
            throw new DomainException('Escreva por que a glosa não procede (pelo menos uma frase).');
        }
        $n = DB::table('clinica_guias')->where('business_id', $businessId)->where('id', $guiaId)->where('situacao', 'glosada')
            ->update(['situacao' => 'recurso', 'recurso' => Crypt::encryptString(trim($texto)), 'recurso_em' => now(), 'recurso_por' => $autorId, 'updated_at' => now()]);
        if ($n === 0) {
            throw new DomainException('Só dá para recorrer de uma guia glosada, uma vez.');
        }
    }

    /** Resposta do recurso: o que o convênio aceitou pagar vira conta a receber; zero encerra como perda. */
    public function responderRecurso(int $businessId, int $autorId, int $guiaId, float $aceito): void
    {
        DB::transaction(function () use ($businessId, $autorId, $guiaId, $aceito) {
            $g = DB::table('clinica_guias')->where('business_id', $businessId)->where('id', $guiaId)->lockForUpdate()->first();
            if ($g === null || $g->situacao !== 'recurso') {
                throw new DomainException('Esta guia não tem recurso esperando resposta.');
            }
            if ($aceito < 0 || round($aceito, 2) > round((float) $g->valor_glosado, 2)) {
                throw new DomainException('O valor aceito passa do que foi glosado.');
            }
            DB::table('clinica_guias')->where('id', $guiaId)->update(['situacao' => $aceito > 0 ? 'paga' : 'perdida', 'valor_recuperado' => round($aceito, 2), 'updated_at' => now()]);
            if ($aceito > 0) {
                $conv = $this->convenio($businessId, (int) $g->convenio_id);
                $this->titulo($businessId, self::ORIGEM_RECURSO, $guiaId, round($aceito, 2), "{$conv->nome} · recurso da guia {$g->numero}", $autorId, (int) $conv->prazo_pagamento_dias);
            }
        });
    }

    /**
     * Conciliação por lote: enviado = liberado + glosado, e liberado contra o que entrou no caixa.
     *
     * @return list<array<string, mixed>>
     */
    public function conciliacao(int $businessId, ?int $convenioId = null): array
    {
        $lotes = DB::table('clinica_lotes as l')->join('clinica_convenios as c', 'c.id', '=', 'l.convenio_id')->where('l.business_id', $businessId)
            ->when($convenioId !== null, fn ($q) => $q->where('l.convenio_id', $convenioId))->orderByDesc('l.id')->limit(200)
            ->get(['l.id', 'l.numero', 'l.valor', 'l.valor_pago', 'l.retorno_em', 'l.created_at', 'c.nome']);
        $titulos = DB::table('fin_titulos')->where('business_id', $businessId)->whereNull('deleted_at')
            ->whereIn('origem_chave', $lotes->map(fn ($l) => NovoTituloAReceber::chave(self::ORIGEM_LOTE, (int) $l->id)))->get(['origem_chave', 'valor_total', 'valor_aberto'])->keyBy('origem_chave');
        $guias = DB::table('clinica_guias')->where('business_id', $businessId)->whereIn('lote_id', $lotes->pluck('id'))->groupBy('lote_id')
            ->get(['lote_id', DB::raw('COUNT(*) as n'), DB::raw('SUM(COALESCE(valor_glosado,0)) as glosado'), DB::raw('SUM(COALESCE(valor_recuperado,0)) as recuperado')])->keyBy('lote_id');

        $parte = ContasDaPessoa::limitada($businessId); // sabe se o lote já caiu, para receber, mas não quanto

        return $lotes->map(function ($l) use ($titulos, $guias, $parte) {
            $t = $titulos->get(NovoTituloAReceber::chave(self::ORIGEM_LOTE, (int) $l->id));

            return ['id' => (int) $l->id, 'convenio' => (string) $l->nome, 'numero' => (int) $l->numero, 'enviado_em' => Carbon::parse($l->created_at)->toDateString(), 'guias' => (int) $guias[$l->id]->n,
                'enviado' => (float) $l->valor, 'liberado' => $l->retorno_em !== null ? (float) $l->valor_pago : null, 'glosado' => (float) $guias[$l->id]->glosado, 'recuperado' => (float) $guias[$l->id]->recuperado,
                'no_caixa' => $parte ? null : ($t !== null ? round((float) $t->valor_total - (float) $t->valor_aberto, 2) : 0.0),
                'situacao' => $l->retorno_em === null ? 'esperando retorno' : ($t !== null && (float) $t->valor_aberto > 0 ? 'liberado, falta cair' : 'conciliado')];
        })->values()->all();
    }

    private function titulo(int $biz, string $origem, int $id, float $valor, string $texto, int $autorId, int $dias): void
    {
        app(CriaTituloAReceber::class)->criarAReceber(new NovoTituloAReceber(businessId: $biz, contatoId: null, valor: $valor, vencimento: now()->addDays($dias),
            descricao: $texto, origemTipo: $origem, origemId: $id, criadoPor: $autorId, metadata: ['source' => 'clinica_convenio']));
    }

    private function convenio(int $businessId, int $id, bool $travar = false): object
    {
        return DB::table('clinica_convenios')->where('business_id', $businessId)->where('id', $id)->when($travar, fn ($q) => $q->lockForUpdate())->first()
            ?? throw new DomainException('Escolha um convênio da lista.');
    }
}
