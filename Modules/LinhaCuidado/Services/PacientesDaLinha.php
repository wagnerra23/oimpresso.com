<?php

namespace Modules\LinhaCuidado\Services;

use App\Contact;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\Checkin;
use Modules\Fisio\Entities\DocumentoPaciente;
use Modules\Fisio\Entities\MedicamentoPaciente;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\TranscricaoDocumento;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Porta única do LinhaCuidado para o paciente comum (ADR 0461 D2/D5 · ADR 0466 · ADR 0485 D1).
 *
 * O `paciente_id` do plano é o id do paciente do NucleoPaciente (`np_pacientes`), que é o dono do
 * paciente desde o lote N2. Quem é a pessoa, se existe nesta empresa, se está bloqueado e quem é o
 * responsável: lido pelo Model do núcleo (`Modules\NucleoPaciente\Entities\Paciente`), que aplica o
 * escopo de empresa. Uma clínica sem o Fisio continua tendo paciente.
 *
 * O que é da ficha de fisioterapia (queixa principal, marcadores de contraindicação, documentos,
 * medicamentos, transcrições da IA e check-in de dor do app) continua lido pelos Models do Fisio,
 * com o `business_id` da sessão explícito além do escopo (Tier 0 · ADR 0093). Sem o Fisio, essas
 * partes voltam vazias. A ficha do Fisio tem o mesmo id do paciente (ADR 0466 item 3).
 */
class PacientesDaLinha
{
    public function disponivel(): bool
    {
        return class_exists(Paciente::class);
    }

    /** O Fisio está instalado? Sem ele, as partes da ficha de fisioterapia voltam vazias. */
    private function comFisio(): bool
    {
        return class_exists(Patient::class);
    }

    /** Existe na empresa da sessão e não está bloqueado? */
    public function existe(int $pacienteId): bool
    {
        if (! $this->disponivel()) {
            return false;
        }

        return Paciente::query()->whereKey($pacienteId)->whereNull('blocked_at')->exists();
    }

    /**
     * Nome de cada paciente, pelo contato que o dono guarda.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function nomes(array $ids): array
    {
        if (! $this->disponivel() || $ids === []) {
            return [];
        }

        return Paciente::query()->with('contact:id,name')->whereKey(array_values(array_unique($ids)))->get()
            ->mapWithKeys(static fn (Paciente $p) => [(int) $p->id => (string) ($p->contact->name ?? 'Paciente #'.$p->id)])
            ->all();
    }

    public function nome(int $pacienteId): ?string
    {
        return $this->nomes([$pacienteId])[$pacienteId] ?? null;
    }

    /**
     * Contato (contacts.id) do paciente, para o aviso pelo WhatsApp via contrato do núcleo
     * (`AvisaClienteWhatsapp`). Null sem o módulo dono, paciente de outra empresa ou bloqueado.
     */
    public function contato(int $pacienteId): ?int
    {
        if (! $this->disponivel()) {
            return null;
        }
        $id = Paciente::query()->whereKey($pacienteId)->whereNull('blocked_at')->value('contact_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * O que o cadastro já sabe do paciente, para preencher documentos sem redigitar (Direitos US-DIREITOS-004).
     * Lê só pelos Models do dono (Fisio): contato, queixa principal e remédios em uso, ainda na lista e sem
     * data de fim passada. Campo vazio no cadastro volta vazio: quem preenche é a pessoa.
     *
     * @return array{nome: string, cpf: string, nascimento: string, municipio: string, uf: string, queixa: string, remedios: list<string>}|null
     */
    public function dadosParaDocumentos(int $pacienteId): ?array
    {
        if (! $this->disponivel()) {
            return null;
        }
        $p = Paciente::query()->with('contact')->whereKey($pacienteId)->whereNull('blocked_at')->first();
        if ($p === null) {
            return null;
        }
        $c = $p->contact;
        $nasc = $c?->dob ?? null;
        $nascimento = '';
        if ($nasc !== null && (string) $nasc !== '') {
            try {
                $nascimento = \Illuminate\Support\Carbon::parse((string) $nasc)->format('d/m/Y');
            } catch (\Throwable) {
                $nascimento = '';
            }
        }

        $remedios = [];
        $modelo = \Modules\Fisio\Entities\MedicamentoPaciente::class;
        if ($this->comFisio() && class_exists($modelo)) {
            $hoje = now()->toDateString();
            $remedios = $modelo::query()->where('patient_id', $p->id)->whereNull('removed_at')
                ->where(static fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>=', $hoje))
                ->orderBy('id')->get()
                ->map(static fn ($m) => trim(implode(' ', array_filter([(string) $m->name, (string) $m->dose]))).($m->frequency ? ' — '.$m->frequency : ''))
                ->values()->all();
        }

        return [
            'nome' => (string) ($c->name ?? ''),
            'cpf' => trim((string) ($c->tax_number ?? '')),
            'nascimento' => $nascimento,
            'municipio' => trim((string) ($c->city ?? '')),
            'uf' => trim((string) ($c->state ?? '')),
            'queixa' => trim((string) ($this->fichaFisio((int) $p->id)?->main_complaint ?? '')),
            'remedios' => $remedios,
        ];
    }

    /**
     * Provas para documentos do Direitos (US-DIREITOS-004): um documento do prontuário por linha,
     * "data · tipo · observação", do mais recente para o mais antigo. Só o que está no prontuário
     * (pendentes e tirados da lista não entram). Quem preenche ainda revisa e ordena.
     *
     * @return list<string>
     */
    public function provasParaDocumentos(int $pacienteId, int $limite = 15): array
    {
        $rotulos = ['exame_imagem' => 'Exame de imagem', 'exame_laboratorial' => 'Exame de laboratório', 'laudo_medico' => 'Laudo médico', 'receita' => 'Receita', 'atestado' => 'Atestado', 'outro' => 'Documento'];

        return array_map(static function (array $d) use ($rotulos): string {
            $data = $d['data'] ? \Illuminate\Support\Carbon::parse($d['data'])->format('d/m/Y') : 'sem data';
            $obs = trim((string) ($d['observacao'] ?? ''));

            return $data.' · '.($rotulos[$d['tipo']] ?? 'Documento').($obs !== '' ? ' · '.mb_substr($obs, 0, 140) : '');
        }, array_slice(array_values(array_filter($this->documentos($pacienteId), static fn (array $d) => ! $d['pendente'])), 0, $limite));
    }

    /**
     * Pacientes da empresa para escolher no plano novo (busca pelo nome).
     *
     * @return list<array{id: int, nome: string}>
     */
    public function buscar(string $q, int $limite = 20): array
    {
        if (! $this->disponivel()) {
            return [];
        }
        $q = trim($q);

        return Paciente::query()->with('contact:id,name')->whereNull('blocked_at')
            ->when($q !== '', static fn ($w) => $w->whereHas('contact', static fn ($c) => $c->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->latest('id')->limit($limite)->get()
            ->map(static fn (Paciente $p) => ['id' => (int) $p->id, 'nome' => (string) ($p->contact->name ?? 'Paciente #'.$p->id)])
            ->values()->all();
    }

    /**
     * Cabeçalho do dossiê: quem é a pessoa (pelo contato) e os marcadores da ficha do Fisio. Paciente bloqueado
     * continua legível (Lei 13.787/2018). Null = não existe nesta empresa (a tela responde 404).
     *
     * @return array{id: int, contact_id: int, nome: string, nascimento: ?string, idade: ?int, cidade: ?string, tem_cpf: bool, alertas: list<string>, bloqueado: bool, responsavel: ?string}|null
     */
    public function ficha(int $pacienteId): ?array
    {
        if (! $this->disponivel()) {
            return null;
        }
        /** @var ?Paciente $p */
        $p = Paciente::query()->where('business_id', $this->empresa())->with(['contact', 'responsavel:id,first_name,last_name'])->find($pacienteId);
        if ($p === null) {
            return null;
        }
        $c = $p->contact;
        $dob = $c instanceof Contact && ! empty($c->getAttribute('dob')) ? Carbon::parse((string) $c->getAttribute('dob')) : null;
        $cidade = $c instanceof Contact ? trim((string) $c->getAttribute('city')) : '';
        $uf = $c instanceof Contact ? strtoupper(trim((string) $c->getAttribute('state'))) : '';
        $cpf = $c instanceof Contact ? preg_replace('/\D/', '', (string) ($c->getAttribute('cpf_cnpj') ?: $c->getAttribute('tax_number'))) : '';

        return [
            'id' => (int) $p->id,
            'contact_id' => (int) $p->contact_id,
            'nome' => (string) ($c->name ?? 'Paciente #'.$p->id),
            'nascimento' => $dob?->toDateString(),
            'idade' => $dob?->age,
            'cidade' => $cidade === '' ? null : ($cidade.(strlen($uf) === 2 ? '/'.$uf : '')),
            'tem_cpf' => strlen((string) $cpf) === 11,
            'alertas' => array_values(array_map('strval', (array) ($this->fichaFisio((int) $p->id)?->condition_flags ?? []))),
            'bloqueado' => $p->blocked_at !== null,
            'responsavel' => $p->responsavel !== null ? trim($p->responsavel->first_name.' '.$p->responsavel->last_name) : null,
        ];
    }

    /**
     * Documentos do prontuário e os enviados pelo app aguardando conferência. Tirados da lista e
     * recusados não entram. Sem caminho de disco: o arquivo abre pela rota do Fisio, que confere a
     * empresa.
     *
     * @return list<array{id: int, tipo: string, data: ?string, anexado_em: ?string, observacao: ?string, origem: string, pendente: bool, anexado_por: ?string}>
     */
    public function documentos(int $pacienteId): array
    {
        if (! $this->comFisio()) {
            return [];
        }
        $docs = DocumentoPaciente::query()
            ->where('business_id', $this->empresa())
            ->where('patient_id', $pacienteId)
            ->whereNull('removed_at')
            ->whereIn('status', [DocumentoPaciente::NO_PRONTUARIO, DocumentoPaciente::PENDENTE])
            ->orderByRaw('COALESCE(document_date, DATE(created_at)) DESC')
            ->orderByDesc('id')
            ->get();
        $nomes = $this->nomesDeUsuario($docs->pluck('created_by')->filter()->map(static fn ($v) => (int) $v)->unique()->values()->all());

        return $docs->map(static fn (DocumentoPaciente $d) => [
            'id' => (int) $d->id,
            'tipo' => (string) $d->kind,
            'data' => $d->document_date?->toDateString(),
            'anexado_em' => $d->created_at?->toDateString(),
            'observacao' => $d->note,
            'origem' => (string) $d->origin,
            'pendente' => $d->status === DocumentoPaciente::PENDENTE,
            'anexado_por' => $d->created_by ? ($nomes[(int) $d->created_by] ?? null) : null,
        ])->values()->all();
    }

    /**
     * Todos os medicamentos, inclusive os tirados da lista (o Histórico do dossiê).
     *
     * @return list<array{id: int, nome: string, dose: ?string, frequencia: ?string, desde: ?string, ate: ?string, origem: string, conferido_por: ?string, removido_em: ?string, motivo: ?string}>
     */
    public function medicamentos(int $pacienteId): array
    {
        if (! $this->comFisio()) {
            return [];
        }
        $lista = MedicamentoPaciente::query()
            ->where('business_id', $this->empresa())
            ->where('patient_id', $pacienteId)
            ->orderByDesc('id')
            ->get();
        $nomes = $this->nomesDeUsuario($lista->pluck('confirmed_by')->filter()->map(static fn ($v) => (int) $v)->unique()->values()->all());

        return $lista->map(static fn (MedicamentoPaciente $m) => [
            'id' => (int) $m->id,
            'nome' => (string) $m->name,
            'dose' => $m->dose,
            'frequencia' => $m->frequency,
            'desde' => $m->started_on?->toDateString(),
            'ate' => $m->ended_on?->toDateString(),
            'origem' => (string) $m->source,
            'conferido_por' => $m->confirmed_by ? ($nomes[(int) $m->confirmed_by] ?? 'equipe') : null,
            'removido_em' => $m->removed_at?->toDateString(),
            'motivo' => $m->removed_reason,
        ])->values()->all();
    }

    /** Transcrições da IA esperando alguém conferir, nos documentos deste paciente. */
    public function transcricoesPendentes(int $pacienteId): int
    {
        if (! $this->comFisio()) {
            return 0;
        }
        $biz = $this->empresa();

        return TranscricaoDocumento::query()
            ->where('business_id', $biz)
            ->where('status', TranscricaoDocumento::PENDENTE)
            ->whereIn('document_id', DocumentoPaciente::query()->where('business_id', $biz)->where('patient_id', $pacienteId)
                ->whereNull('removed_at')->select('id'))
            ->count();
    }

    /**
     * Autorrelato de dor no app (check-in), nos últimos dias. Null quando não houve registro.
     *
     * @return array{media: float, registros: int, ultimo: string}|null
     */
    public function dorNoApp(int $pacienteId, int $dias = 30): ?array
    {
        if (! $this->comFisio()) {
            return null;
        }
        $linhas = Checkin::query()
            ->where('business_id', $this->empresa())
            ->where('patient_id', $pacienteId)
            ->whereNotNull('pain')
            ->where('date', '>=', now()->subDays($dias)->toDateString())
            ->orderByDesc('date')
            ->get(['pain', 'date']);
        if ($linhas->isEmpty()) {
            return null;
        }

        return [
            'media' => round((float) $linhas->avg('pain'), 1),
            'registros' => $linhas->count(),
            'ultimo' => Carbon::parse((string) $linhas->first()->getRawOriginal('date'))->toDateString(),
        ];
    }

    /** A ficha de fisioterapia do paciente, nesta empresa; null sem o Fisio ou sem ficha. */
    private function fichaFisio(int $pacienteId): ?Patient
    {
        if (! $this->comFisio()) {
            return null;
        }

        return Patient::query()->where('business_id', $this->empresa())->whereKey($pacienteId)->first();
    }

    private function empresa(): int
    {
        return (int) session('user.business_id');
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function nomesDeUsuario(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('users')->whereIn('id', $ids)->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(static fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)])->all();
    }
}