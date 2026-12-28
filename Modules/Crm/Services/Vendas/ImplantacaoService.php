<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use App\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Implantação do cliente novo (US-CRM-109 a US-CRM-111): tarefas com prazo e dependência, pausa, horas,
 * treinos, riscos, aceite, contatos de 7/30/60/90 dias e satisfação.
 *
 * Prazo é sempre recalculado do início, das dependências e do que já foi feito; pausa por culpa do cliente
 * empurra o que falta e não conta como atraso da equipe. Tier 0 (ADR 0093): `$businessId` sempre filtrado.
 */
final class ImplantacaoService
{
    public const TIPOS = ['hora', 'treino', 'risco', 'contato', 'satisfacao', 'aceite', 'reuniao', 'retencao', 'nota'];

    public const CONTATOS = [7, 30, 60, 90];

    public function __construct(
        private readonly RecursosDeVendas $recursos,
        private readonly AjustesDeVendas $ajustes,
        private readonly ModelosDeImplantacao $modelos,
    ) {}

    /** @param array<string, mixed> $d contact_id, titulo, ramo, inicio, responsavel_id, deal_id?, fechamento_id?, modelo_id?, prometido?, rede_de_id? */
    public function criar(int $businessId, array $d, int $userId): int
    {
        return DB::transaction(function () use ($businessId, $d, $userId) {
            if (! DB::table('contacts')->where('business_id', $businessId)->where('id', $d['contact_id'])->exists() || ! DB::table('users')->where('business_id', $businessId)->where('id', $d['responsavel_id'])->exists()) {
                throw new \DomainException('Escolha o cliente e o responsável desta empresa.');
            }
            if (! empty($d['rede_de_id']) && ! DB::table('crm_implantacoes')->where('business_id', $businessId)->whereNull('rede_de_id')->where('id', $d['rede_de_id'])->exists()) {
                throw new \DomainException('O projeto da rede não existe.');
            }
            $f = ! empty($d['fechamento_id']) ? DB::table('crm_fechamentos')->where('business_id', $businessId)->where('id', $d['fechamento_id'])->first() : null;
            if ($f !== null && ($ja = DB::table('crm_implantacoes')->where('business_id', $businessId)->where('fechamento_id', $f->id)->value('id')) !== null) {
                return (int) $ja; // clique duplo
            }
            $titulo = mb_substr(trim((string) $d['titulo']), 0, 191);
            if ($f === null) { // clique duplo na implantação avulsa: o mesmo cliente, título e início é a mesma
                DB::table('contacts')->where('business_id', $businessId)->where('id', $d['contact_id'])->lockForUpdate()->value('id');
                $ja = DB::table('crm_implantacoes')->where('business_id', $businessId)->where('contact_id', $d['contact_id'])->where('titulo', $titulo)->where('inicio', Carbon::parse($d['inicio'])->toDateString())->whereIn('situacao', ['andamento', 'pausada'])->lockForUpdate()->value('id');
                if ($ja !== null) {
                    return (int) $ja;
                }
            }
            $ramo = isset(ModelosDeImplantacao::RAMOS[$d['ramo'] ?? '']) ? $d['ramo'] : 'geral';
            $id = (int) DB::table('crm_implantacoes')->insertGetId([
                'business_id' => $businessId, 'deal_id' => $d['deal_id'] ?? null, 'fechamento_id' => $f->id ?? null, 'contact_id' => (int) $d['contact_id'], 'rede_de_id' => $d['rede_de_id'] ?? null,
                'titulo' => $titulo, 'ramo' => $ramo, 'responsavel_id' => (int) $d['responsavel_id'], 'inicio' => Carbon::parse($d['inicio'])->toDateString(),
                'prometido' => ($f->prometido ?? $d['prometido'] ?? null) ?: null, 'horas_vendidas' => (int) ($f->horas_vendidas ?? 0), 'valor_vendido' => (string) ($f->valor_unico ?? 0), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($this->modelos->tarefas($businessId, $ramo, ! empty($d['modelo_id']) ? (int) $d['modelo_id'] : null) as $n => $t) {
                DB::table('crm_implantacao_tarefas')->insert(['business_id' => $businessId, 'implantacao_id' => $id, 'chave' => $t['chave'], 'fase' => $t['fase'], 'titulo' => $t['titulo'], 'de_quem' => $t['de_quem'], 'dias' => $t['dias'],
                    'depende_de' => $t['depende_de'], 'responsavel_id' => $t['de_quem'] === 'equipe' ? (int) $d['responsavel_id'] : null, 'ordem' => $n, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->recalcular($businessId, $id);
            if (! empty($d['prometido']) || $f?->prometido) {
                $this->registrar($businessId, $id, 'nota', 'Passagem da venda', ['texto' => (string) ($f->prometido ?? $d['prometido']), 'feito' => true], $userId);
            }

            return $id;
        });
    }

    /** Refaz os prazos do que falta: começa depois da tarefa de que depende. */
    public function recalcular(int $businessId, int $id): void
    {
        $i = $this->linha($businessId, $id);
        $tarefas = DB::table('crm_implantacao_tarefas')->where('business_id', $businessId)->where('implantacao_id', $id)->orderBy('ordem')->get()->keyBy('chave');
        $folgas = DiasUteis::folgas($businessId, Carbon::parse($i->inicio));
        $base = DiasUteis::proximo(Carbon::parse($i->inicio), $folgas);
        $fim = [];
        $ultimo = null;
        foreach ($tarefas as $c => $t) {
            if ($t->feita_em !== null) {
                $fim[$c] = Carbon::parse($t->feita_em)->startOfDay();
            } else {
                $comeca = $t->depende_de !== null && isset($fim[$t->depende_de]) ? DiasUteis::proximo($fim[$t->depende_de]->copy()->addDay(), $folgas) : $base;
                $fim[$c] = DiasUteis::terminaEm($comeca, (int) $t->dias + (int) $t->empurrada, $folgas);
                DB::table('crm_implantacao_tarefas')->where('id', $t->id)->update(['prazo' => $fim[$c]->toDateString(), 'updated_at' => now()]);
            }
            $ultimo = $ultimo === null || $fim[$c]->gt($ultimo) ? $fim[$c] : $ultimo;
        }
        DB::table('crm_implantacoes')->where('id', $id)->update(['prazo' => $ultimo?->toDateString(), 'updated_at' => now()]);
    }

    public function mudarInicio(int $businessId, int $id, Carbon $inicio, int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $inicio, $userId) {
            $i = $this->aberta($businessId, $id);
            DB::table('crm_implantacoes')->where('id', $id)->update(['inicio' => $inicio->toDateString(), 'updated_at' => now()]);
            $this->recalcular($businessId, $id);
            $this->registrar($businessId, $id, 'nota', 'Início mudou de '.Carbon::parse($i->inicio)->format('d/m/Y').' para '.$inicio->format('d/m/Y'), ['feito' => true], $userId);
        });
    }

    /** @param int|null $userId nulo quando o cliente marca pelo link */
    public function concluirTarefa(int $businessId, int $id, int $tarefaId, ?int $userId, ?string $clienteNome = null): void
    {
        DB::transaction(function () use ($businessId, $id, $tarefaId, $userId, $clienteNome) {
            $i = $this->aberta($businessId, $id);
            $t = DB::table('crm_implantacao_tarefas')->where('business_id', $businessId)->where('implantacao_id', $id)->where('id', $tarefaId)->first();
            abort_if($t === null || ($userId === null && $t->de_quem !== 'cliente'), 404);
            if ($t->feita_em !== null) {
                return;
            }
            if ($i->situacao === 'pausada') {
                throw new \DomainException('A implantação está pausada. Retome antes.');
            }
            if ($t->depende_de !== null) {
                $antes = DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->where('chave', $t->depende_de)->first();
                if ($antes !== null && $antes->feita_em === null) {
                    throw new \DomainException("Antes, termine: {$antes->titulo}.");
                }
            }
            DB::table('crm_implantacao_tarefas')->where('id', $tarefaId)->update(['feita_em' => now(), 'feita_por' => $userId, 'feita_por_nome' => $clienteNome !== null ? mb_substr($clienteNome, 0, 120) : null, 'updated_at' => now()]);
            $this->recalcular($businessId, $id);
        });
    }

    public function desfazerTarefa(int $businessId, int $id, int $tarefaId, int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $tarefaId, $userId) {
            $this->aberta($businessId, $id);
            $t = DB::table('crm_implantacao_tarefas')->where('business_id', $businessId)->where('implantacao_id', $id)->where('id', $tarefaId)->first();
            abort_if($t === null, 404);
            if (DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->where('depende_de', $t->chave)->whereNotNull('feita_em')->exists()) {
                throw new \DomainException('Há tarefa feita que depende desta. Desfaça a outra antes.');
            }
            $this->desfazerAceite($businessId, $id, (string) $t->fase, $userId);
            DB::table('crm_implantacao_tarefas')->where('id', $tarefaId)->update(['feita_em' => null, 'feita_por' => null, 'feita_por_nome' => null, 'updated_at' => now()]);
            $this->recalcular($businessId, $id);
            $this->registrar($businessId, $id, 'nota', 'Tarefa reaberta: '.$t->titulo, ['feito' => true], $userId);
        });
    }

    /** A fase voltou a ter tarefa por fazer: o aceite dela deixa de valer e fica escrito quem tinha aprovado. */
    private function desfazerAceite(int $businessId, int $id, string $fase, int $userId): void
    {
        $a = DB::table('crm_implantacao_registros')->where('business_id', $businessId)->where('implantacao_id', $id)->where('tipo', 'aceite')->where('titulo', $fase)->first(['id', 'texto']);
        if ($a !== null) {
            DB::table('crm_implantacao_registros')->where('id', $a->id)->update(['tipo' => 'nota', 'titulo' => mb_substr("Aceite desfeito: {$fase}", 0, 191), 'texto' => trim($a->texto.' A fase voltou a ter tarefa por fazer.'), 'user_id' => $userId, 'updated_at' => now()]);
        }
    }

    /** @param array<string, mixed> $d titulo, fase, de_quem, dias, depende_de */
    public function acrescentarTarefa(int $businessId, int $id, array $d, int $userId): int
    {
        return DB::transaction(function () use ($businessId, $id, $d, $userId) {
            $i = $this->aberta($businessId, $id);
            if (! empty($d['depende_de']) && ! DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->where('chave', $d['depende_de'])->exists()) {
                throw new \DomainException('A tarefa anterior não existe.');
            }
            $t = ModelosDeImplantacao::conferir([['depende_de' => null, 'chave' => 'x'.Str::lower(Str::random(8))] + $d])[0];
            $novo = (int) DB::table('crm_implantacao_tarefas')->insertGetId(['business_id' => $businessId, 'implantacao_id' => $id, 'chave' => $t['chave'], 'fase' => $t['fase'], 'titulo' => $t['titulo'], 'de_quem' => $t['de_quem'], 'dias' => $t['dias'], 'depende_de' => $d['depende_de'] ?? null,
                'responsavel_id' => $t['de_quem'] === 'equipe' ? $i->responsavel_id : null, 'ordem' => 1 + (int) DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->max('ordem'), 'created_at' => now(), 'updated_at' => now()]);
            $this->desfazerAceite($businessId, $id, (string) $t['fase'], $userId);
            $this->recalcular($businessId, $id);

            return $novo;
        });
    }

    public function pausar(int $businessId, int $id, string $deQuem, string $motivo, int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $deQuem, $motivo, $userId) {
            $i = $this->aberta($businessId, $id);
            if ($i->situacao === 'pausada') {
                throw new \DomainException('Já está pausada.');
            }
            if (! in_array($deQuem, ['cliente', 'equipe'], true) || trim($motivo) === '') {
                throw new \DomainException('Diga de quem é a espera e o motivo.');
            }
            DB::table('crm_implantacoes')->where('id', $id)->update(['situacao' => 'pausada', 'pausada_desde' => today()->toDateString(), 'pausa_de' => $deQuem, 'pausa_motivo' => mb_substr(trim($motivo), 0, 500), 'updated_at' => now()]);
            $this->registrar($businessId, $id, 'nota', 'Pausada, esperando '.($deQuem === 'cliente' ? 'o cliente' : 'a equipe'), ['texto' => $motivo, 'feito' => true], $userId);
        });
    }

    public function retomar(int $businessId, int $id, int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $userId) {
            $i = $this->aberta($businessId, $id);
            if ($i->situacao !== 'pausada') {
                return;
            }
            $dias = DiasUteis::entre(Carbon::parse($i->pausada_desde), today(), DiasUteis::folgas($businessId, Carbon::parse($i->pausada_desde)));
            $doCliente = $i->pausa_de === 'cliente' ? $dias : 0;
            DB::table('crm_implantacoes')->where('id', $id)->update(['situacao' => 'andamento', 'pausada_desde' => null, 'pausa_de' => null, 'pausa_motivo' => null, 'dias_pausada_cliente' => (int) $i->dias_pausada_cliente + $doCliente, 'updated_at' => now()]);
            if ($doCliente > 0) { // empurra as tarefas que estavam na vez; as que dependem delas andam junto
                $feitas = DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->whereNotNull('feita_em')->pluck('chave')->all();
                DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->whereNull('feita_em')->where(fn ($q) => $q->whereNull('depende_de')->orWhereIn('depende_de', $feitas))
                    ->update(['empurrada' => DB::raw('empurrada + '.$doCliente)]);
                $this->recalcular($businessId, $id);
            }
            $this->registrar($businessId, $id, 'nota', "Retomada depois de {$dias} dia(s) útil(eis)", ['feito' => true], $userId);
        });
    }

    /**
     * Hora, treino, risco, contato, satisfação, aceite de fase, reunião ou anotação.
     *
     * @param  array<string, mixed>  $d  texto, data, minutos, nota, dados, responsavel_id, feito
     */
    public function registrar(int $businessId, int $id, string $tipo, string $titulo, array $d, ?int $userId): int
    {
        $this->linha($businessId, $id);
        if (! in_array($tipo, self::TIPOS, true) || trim($titulo) === '') {
            throw new \DomainException('Diga o que está registrando.');
        }
        if ($tipo === 'hora' && ((int) ($d['minutos'] ?? 0) < 1 || (int) $d['minutos'] > 1440)) {
            throw new \DomainException('Informe o tempo, de 1 minuto a 24 horas.');
        }
        if ($tipo === 'hora' && ! empty($d['data']) && Carbon::parse($d['data'])->startOfDay()->gt(today())) {
            throw new \DomainException('Hora trabalhada é de hoje ou de antes.');
        }
        if ($tipo === 'satisfacao' && (! is_numeric($d['nota'] ?? null) || (int) $d['nota'] < 0 || (int) $d['nota'] > 10)) {
            throw new \DomainException('A nota vai de 0 a 10.');
        }
        if ($tipo === 'treino' && array_filter((array) ($d['dados']['participantes'] ?? [])) === [] && ! empty($d['feito'])) {
            throw new \DomainException('Diga quem participou do treinamento.');
        }
        if ($tipo === 'risco' && (empty($d['responsavel_id']) || empty($d['data']))) {
            throw new \DomainException('Risco precisa de dono e de data.');
        }
        if (! empty($d['responsavel_id']) && ! DB::table('users')->where('business_id', $businessId)->where('id', $d['responsavel_id'])->exists()) {
            throw new \DomainException('Escolha um responsável desta empresa.');
        }

        return (int) DB::table('crm_implantacao_registros')->insertGetId(['business_id' => $businessId, 'implantacao_id' => $id, 'tipo' => $tipo, 'titulo' => mb_substr(trim($titulo), 0, 191), 'texto' => ($d['texto'] ?? null) ? mb_substr((string) $d['texto'], 0, 5000) : null,
            'data' => ! empty($d['data']) ? Carbon::parse($d['data'])->toDateString() : today()->toDateString(), 'minutos' => $d['minutos'] ?? null, 'nota' => isset($d['nota']) ? (int) $d['nota'] : null, 'dados' => ! empty($d['dados']) ? json_encode($d['dados'], JSON_UNESCAPED_UNICODE) : null,
            'responsavel_id' => $d['responsavel_id'] ?? null, 'feito_em' => ! empty($d['feito']) || in_array($tipo, ['hora', 'satisfacao', 'aceite', 'nota'], true) ? now() : null, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Marca feito o que estava marcado para acontecer: contato, reunião, treino, risco resolvido. */
    public function feito(int $businessId, int $id, int $registroId, ?string $texto, array $dados, int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $registroId, $texto, $dados, $userId) {
            $r = DB::table('crm_implantacao_registros')->where('business_id', $businessId)->where('implantacao_id', $id)->where('id', $registroId)->lockForUpdate()->first();
            abort_if($r === null, 404);
            if ($r->feito_em !== null) {
                return;
            }
            $dados = array_merge((array) json_decode((string) $r->dados, true), $dados);
            if ($r->tipo === 'treino' && array_filter((array) ($dados['participantes'] ?? [])) === []) {
                throw new \DomainException('Diga quem participou do treinamento.');
            }
            DB::table('crm_implantacao_registros')->where('id', $registroId)->update(['feito_em' => now(), 'user_id' => $userId, 'texto' => $texto !== null && trim($texto) !== '' ? trim(($r->texto ? $r->texto."\n" : '').mb_substr($texto, 0, 2000)) : $r->texto,
                'dados' => $dados !== [] ? json_encode($dados, JSON_UNESCAPED_UNICODE) : null, 'updated_at' => now()]);
        });
    }

    /** O cliente começou a usar: marca os contatos de 7, 30, 60 e 90 dias e as reuniões de resultado a cada três meses. */
    public function comecouAUsar(int $businessId, int $id, Carbon $dia, int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $dia, $userId) {
            $i = $this->linha($businessId, $id);
            if ($i->entrou_em_uso !== null) {
                throw new \DomainException('O começo do uso já foi marcado.');
            }
            if ($dia->isFuture()) {
                throw new \DomainException('Marque quando o cliente começar de verdade.');
            }
            DB::table('crm_implantacoes')->where('id', $id)->update(['entrou_em_uso' => $dia->toDateString(), 'updated_at' => now()]);
            if ($this->recursos->ligado($businessId, 'primeiros_90_dias')) {
                $folgas = DiasUteis::folgas($businessId, $dia);
                foreach (self::CONTATOS as $d) {
                    $this->registrar($businessId, $id, 'contato', "Contato de {$d} dias", ['data' => DiasUteis::proximo($dia->copy()->addDays($d), $folgas), 'responsavel_id' => (int) $i->responsavel_id, 'dados' => ['dias' => $d]], $userId);
                }
                foreach ([3, 6, 9, 12] as $m) {
                    $this->registrar($businessId, $id, 'reuniao', "Reunião de resultado, {$m} meses", ['data' => DiasUteis::proximo($dia->copy()->addMonthsNoOverflow($m), $folgas), 'responsavel_id' => (int) $i->responsavel_id, 'dados' => ['meses' => $m]], $userId);
                }
            }
        });
    }

    /** Aceite de uma fase: só quando as tarefas dela terminaram. Guarda quem aprovou. */
    public function aceitarFase(int $businessId, int $id, string $fase, string $quem, ?int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $fase, $quem, $userId) {
            $this->linha($businessId, $id);
            $t = DB::table('crm_implantacao_tarefas')->where('business_id', $businessId)->where('implantacao_id', $id)->where('fase', $fase)->get();
            if ($t->isEmpty() || $t->whereNull('feita_em')->isNotEmpty()) {
                throw new \DomainException('A fase ainda tem tarefa por fazer.');
            }
            if (mb_strlen(trim($quem)) < 3) {
                throw new \DomainException('Diga quem aprovou.');
            }
            $ja = DB::table('crm_implantacao_registros')->where('implantacao_id', $id)->where('tipo', 'aceite')->where('titulo', $fase)->first(['texto']);
            if ($ja !== null) {
                if ($ja->texto === 'Aprovado por '.trim($quem)) {
                    return; // segundo clique
                }
                throw new \DomainException('Esta fase já foi aceita. '.$ja->texto.'.');
            }
            $this->registrar($businessId, $id, 'aceite', $fase, ['texto' => 'Aprovado por '.trim($quem), 'dados' => ['quem' => trim($quem), 'pelo_link' => $userId === null]], $userId);
        });
    }

    /** Encerra com o aceite do cliente e passa para o suporte. */
    public function encerrar(int $businessId, int $id, string $quem, ?int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $quem, $userId) {
            $i = $this->linha($businessId, $id);
            if ($i->situacao === 'concluida') {
                return;
            }
            $this->aberta($businessId, $id);
            $faltam = DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->whereNull('feita_em')->count();
            $riscos = DB::table('crm_implantacao_registros')->where('implantacao_id', $id)->where('tipo', 'risco')->whereNull('feito_em')->count();
            if ($faltam > 0 || $riscos > 0) {
                throw new \DomainException($faltam > 0 ? "Faltam {$faltam} tarefa(s)." : "Há {$riscos} risco(s) em aberto.");
            }
            if (mb_strlen(trim($quem)) < 3) {
                throw new \DomainException('Diga quem do cliente aceitou.');
            }
            DB::table('crm_implantacoes')->where('id', $id)->update(['situacao' => 'concluida', 'concluida_em' => now(), 'aceita_por' => mb_substr(trim($quem), 0, 120), 'updated_at' => now()]);
            $this->registrar($businessId, $id, 'aceite', 'Implantação concluída', ['texto' => 'Aceita por '.trim($quem).'. O atendimento passa para o suporte.', 'dados' => ['quem' => trim($quem), 'pelo_link' => $userId === null]], $userId);
            $this->passarParaSuporte($businessId, $i, $userId);
        });
    }

    /** Quem é do suporte recebe o cliente e a tarefa de se apresentar, com o que foi prometido e quem foi treinado. Sem ninguém escolhido nos ajustes, nada muda. */
    private function passarParaSuporte(int $businessId, object $i, ?int $userId): void
    {
        $suporte = (int) ($this->ajustes->ler($businessId, 'capacidade')['suporte_id'] ?? 0);
        if ($suporte <= 0 || ! DB::table('users')->where('business_id', $businessId)->where('id', $suporte)->whereNull('deleted_at')->exists()) {
            return;
        }
        $treinados = DB::table('crm_implantacao_registros')->where('business_id', $businessId)->where('implantacao_id', $i->id)->where('tipo', 'treino')->whereNotNull('feito_em')->pluck('dados')->flatMap(fn ($d) => (array) (json_decode((string) $d, true)['participantes'] ?? []))->filter()->unique()->implode(', ');
        $texto = implode("\n", array_filter([$i->prometido ? 'Prometido: '.$i->prometido : null, $treinados !== '' ? 'Treinados: '.$treinados : null]));
        DB::table('crm_implantacoes')->where('id', $i->id)->update(['responsavel_id' => $suporte]);
        $this->registrar($businessId, (int) $i->id, 'contato', 'Suporte se apresenta ao cliente', ['texto' => $texto, 'data' => DiasUteis::somar(today(), 1, DiasUteis::folgas($businessId, today()))->toDateString(), 'responsavel_id' => $suporte], $userId);
    }

    public function cancelar(int $businessId, int $id, string $motivo, int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $motivo, $userId) {
            $this->aberta($businessId, $id);
            if (mb_strlen(trim($motivo)) < 3) {
                throw new \DomainException('Diga por que está cancelando.');
            }
            DB::table('crm_implantacoes')->where('id', $id)->update(['situacao' => 'cancelada', 'token_hash' => null, 'updated_at' => now()]);
            $this->registrar($businessId, $id, 'nota', 'Implantação cancelada', ['texto' => $motivo, 'feito' => true], $userId);
        });
    }

    public function link(int $businessId, int $id, int $userId): string
    {
        $this->aberta($businessId, $id);
        $token = Str::random(48);
        DB::table('crm_implantacoes')->where('business_id', $businessId)->where('id', $id)->update(['token_hash' => hash('sha256', $token), 'updated_at' => now()]);
        $this->registrar($businessId, $id, 'nota', 'Link do cliente gerado', ['feito' => true], $userId);

        return url('/implantacao/'.$token);
    }

    public function peloLink(string $token): ?object
    {
        $i = DB::table('crm_implantacoes')->where('token_hash', hash('sha256', $token))->first();

        return $i !== null && $this->recursos->ligado((int) $i->business_id, 'link_da_implantacao') ? $i : null;
    }

    /** @return array<string, mixed> só o que o cliente precisa: nunca horas, valor, risco, anotação nem o que foi prometido por dentro */
    public function paraCliente(object $i): array
    {
        $t = $this->tarefas((int) $i->business_id, (int) $i->id);

        return ['empresa' => (string) DB::table('business')->where('id', $i->business_id)->value('name'), 'titulo' => (string) $i->titulo, 'situacao' => (string) $i->situacao, 'inicio' => Carbon::parse($i->inicio)->format('d/m/Y'),
            'prazo' => $i->prazo ? Carbon::parse($i->prazo)->format('d/m/Y') : null, 'feitas' => count(array_filter($t, fn ($x) => $x['feita'])), 'total' => count($t),
            'aulas' => app(AjustesDeVendas::class)->ler((int) $i->business_id, 'trilhas')['trilhas'],
            'tarefas' => array_map(fn ($x) => array_intersect_key($x, array_flip(['id', 'fase', 'titulo', 'de_quem', 'prazo', 'feita', 'liberada'])), $t)];
    }

    /** @return list<array<string, mixed>> */
    public function tarefas(int $businessId, int $id): array
    {
        $l = DB::table('crm_implantacao_tarefas as t')->leftJoin('users as u', 'u.id', '=', 't.responsavel_id')->where('t.business_id', $businessId)->where('t.implantacao_id', $id)->orderBy('t.ordem')->get(['t.*', 'u.first_name']);
        $feitas = $l->whereNotNull('feita_em')->pluck('chave')->all();

        return $l->map(fn ($t) => ['id' => (int) $t->id, 'chave' => (string) $t->chave, 'fase' => (string) $t->fase, 'titulo' => (string) $t->titulo, 'de_quem' => (string) $t->de_quem, 'dias' => (int) $t->dias, 'depende_de' => $t->depende_de,
            'prazo' => $t->prazo ? Carbon::parse($t->prazo)->format('d/m/Y') : null, 'atrasada' => $t->feita_em === null && $t->prazo !== null && Carbon::parse($t->prazo)->lt(today()), 'feita' => $t->feita_em !== null,
            'feita_em' => $t->feita_em ? Carbon::parse($t->feita_em)->format('d/m/Y') : null, 'feita_por_nome' => $t->feita_por_nome, 'responsavel' => $t->first_name, 'liberada' => $t->depende_de === null || in_array($t->depende_de, $feitas, true)])->all();
    }

    /**
     * Quadro com todas as implantações: andamento, atraso da equipe e de quem é a vez.
     *
     * @return list<array<string, mixed>>
     */
    public function quadro(int $businessId): array
    {
        $l = DB::table('crm_implantacoes as i')->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'i.contact_id')->where('c.business_id', $businessId))->leftJoin('users as u', 'u.id', '=', 'i.responsavel_id')
            ->where('i.business_id', $businessId)->orderByRaw("FIELD(i.situacao, 'andamento', 'pausada', 'concluida', 'cancelada')")->orderBy('i.prazo')->limit(500)
            ->get(['i.*', 'c.name', 'c.supplier_business_name', 'u.first_name']);
        $t = DB::table('crm_implantacao_tarefas')->where('business_id', $businessId)->whereIn('implantacao_id', $l->pluck('id'))->orderBy('ordem')->get()->groupBy('implantacao_id');

        $folgas = DiasUteis::folgas($businessId, today()->subYear());

        return $l->map(function ($i) use ($t, $folgas) {
            $tarefas = $t->get($i->id) ?? collect();
            $feitas = $tarefas->whereNotNull('feita_em');
            $chaves = $feitas->pluck('chave')->all();
            $vez = $tarefas->first(fn ($x) => $x->feita_em === null && ($x->depende_de === null || in_array($x->depende_de, $chaves, true)));
            $atrasadas = $tarefas->filter(fn ($x) => $x->feita_em === null && $x->prazo !== null && Carbon::parse($x->prazo)->lt(today()));

            return ['id' => (int) $i->id, 'titulo' => (string) $i->titulo, 'cliente' => trim((string) ($i->supplier_business_name ?: $i->name)), 'ramo' => ModelosDeImplantacao::RAMOS[$i->ramo] ?? $i->ramo, 'situacao' => (string) $i->situacao, 'responsavel' => $i->first_name, 'rede_de_id' => $i->rede_de_id,
                'inicio' => Carbon::parse($i->inicio)->format('d/m/Y'), 'prazo' => $i->prazo ? Carbon::parse($i->prazo)->format('d/m/Y') : null, 'feitas' => $feitas->count(), 'total' => $tarefas->count(), 'vez_de' => $i->situacao === 'andamento' ? $vez?->de_quem : null, 'proxima' => $i->situacao === 'andamento' ? $vez?->titulo : null,
                'dias_de_atraso' => $i->situacao === 'andamento' ? (int) $atrasadas->where('de_quem', 'equipe')->max(fn ($x) => DiasUteis::entre(Carbon::parse($x->prazo), today(), $folgas)) : 0,
                'cliente_atrasado' => $i->situacao === 'andamento' && $atrasadas->where('de_quem', 'cliente')->isNotEmpty(), 'pausa_motivo' => $i->pausa_motivo, 'entrou_em_uso' => $i->entrou_em_uso];
        })->all();
    }

    /** @return array{vendidas: float, gastas: float, valor_vendido: float, custo_da_hora: float, custo: float, lucro: float} */
    public function contaDeHoras(int $businessId, int $id): array
    {
        $i = $this->linha($businessId, $id);
        $gastas = round(((int) DB::table('crm_implantacao_registros')->where('business_id', $businessId)->where('implantacao_id', $id)->where('tipo', 'hora')->sum('minutos')) / 60, 2);
        $custo = round($gastas * (float) $this->ajustes->ler($businessId, 'capacidade')['custo_hora'], 2);

        return ['vendidas' => (float) $i->horas_vendidas, 'gastas' => $gastas, 'valor_vendido' => round((float) $i->valor_vendido, 2), 'custo_da_hora' => (float) $this->ajustes->ler($businessId, 'capacidade')['custo_hora'], 'custo' => $custo, 'lucro' => round((float) $i->valor_vendido - $custo, 2)];
    }

    /** @return array{limite: int, no_mes: int, cabem: int|null} implantações que começam no mês contra o que a equipe aguenta */
    public function capacidade(int $businessId, Carbon $mes): array
    {
        $limite = (int) $this->ajustes->ler($businessId, 'capacidade')['por_mes'];
        $n = DB::table('crm_implantacoes')->where('business_id', $businessId)->where('situacao', '!=', 'cancelada')->whereBetween('inicio', [$mes->copy()->startOfMonth()->toDateString(), $mes->copy()->endOfMonth()->toDateString()])->count();

        return ['limite' => $limite, 'no_mes' => $n, 'cabem' => $limite > 0 ? max(0, $limite - $n) : null];
    }

    /** Liga a implantação à empresa do cliente no sistema. Só a operadora, que é quem cadastra as empresas. */
    public function ligarEmpresa(int $businessId, int $id, ?int $empresaId, User $user): void
    {
        EmpresaOperadora::exigir($businessId);
        abort_unless($user->can('superadmin'), 403);
        $this->linha($businessId, $id);
        if ($empresaId !== null && ! DB::table('business')->where('id', $empresaId)->exists()) {
            throw new \DomainException('Esta empresa não existe.');
        }
        DB::table('crm_implantacoes')->where('id', $id)->update(['empresa_id' => $empresaId, 'updated_at' => now()]);
    }

    /** Mostra ou esconde, na tela inicial da empresa do cliente, a lista dos primeiros passos. Só a operadora, na empresa ligada a esta implantação. */
    public function primeirosPassos(int $businessId, int $id, bool $sim, User $user): void
    {
        EmpresaOperadora::exigir($businessId);
        abort_unless($user->can('superadmin'), 403);
        $i = $this->linha($businessId, $id);
        if ($i->empresa_id === null) {
            throw new \DomainException('Ligue antes a implantação à empresa do cliente.');
        }
        app(\App\Services\Dashboard\PrimeirosPassosService::class)->ligar((int) $i->empresa_id, $sim);
        $this->registrar($businessId, $id, 'nota', $sim ? 'Primeiros passos mostrados ao cliente' : 'Primeiros passos escondidos', ['feito' => true], (int) $user->id);
    }

    public function linha(int $businessId, int $id): object
    {
        $i = DB::table('crm_implantacoes')->where('business_id', $businessId)->where('id', $id)->first();
        abort_if($i === null, 404);

        return $i;
    }

    private function aberta(int $businessId, int $id): object
    {
        $i = DB::table('crm_implantacoes')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first();
        abort_if($i === null, 404);
        if (in_array($i->situacao, ['concluida', 'cancelada'], true)) {
            throw new \DomainException('Esta implantação já foi encerrada.');
        }

        return $i;
    }
}
