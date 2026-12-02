<?php

namespace Modules\LinhaCuidado\Services;

use Modules\Fisio\Entities\Patient;

/**
 * Porta única do LinhaCuidado para o paciente comum (ADR 0461 D2/D5).
 *
 * O `paciente_id` do plano é o mesmo id que o NucleoPaciente usa (`np_*.paciente_id`): o paciente
 * do portal do Fisio, que continua sendo o app do paciente (D5). O LinhaCuidado NUNCA lê a tabela
 * dele: lê só pelo Model do módulo dono (`Modules\Fisio\Entities\Patient`), que já aplica o escopo
 * de empresa. Sem o módulo dono instalado, não há paciente — a tela avisa em vez de quebrar.
 */
class PacientesDaLinha
{
    public function disponivel(): bool
    {
        return class_exists(Patient::class);
    }

    /** Existe na empresa da sessão e não está bloqueado? */
    public function existe(int $pacienteId): bool
    {
        if (! $this->disponivel()) {
            return false;
        }

        return Patient::query()->whereKey($pacienteId)->whereNull('blocked_at')->exists();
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

        return Patient::query()->with('contact:id,name')->whereKey(array_values(array_unique($ids)))->get()
            ->mapWithKeys(static fn (Patient $p) => [(int) $p->id => (string) ($p->contact->name ?? 'Paciente #'.$p->id)])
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
        $id = Patient::query()->whereKey($pacienteId)->whereNull('blocked_at')->value('contact_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * O que o cadastro já sabe do paciente, para preencher documentos sem redigitar (Direitos US-DIREITOS-004).
     * Lê só pelos Models do dono (Fisio): contato, queixa principal e remédios em uso, ainda na lista e sem
     * data de fim passada. Campo vazio no cadastro volta vazio: quem preenche é a pessoa.
     *
     * @return array{nome: string, cpf: string, nascimento: string, municipio: string, uf: string, queixa: string, remedios: list<string>}|null
     */
    public function ficha(int $pacienteId): ?array
    {
        if (! $this->disponivel()) {
            return null;
        }
        $p = Patient::query()->with('contact')->whereKey($pacienteId)->whereNull('blocked_at')->first();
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
        if (class_exists($modelo)) {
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
            'queixa' => trim((string) ($p->main_complaint ?? '')),
            'remedios' => $remedios,
        ];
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

        return Patient::query()->with('contact:id,name')->whereNull('blocked_at')
            ->when($q !== '', static fn ($w) => $w->whereHas('contact', static fn ($c) => $c->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->latest('id')->limit($limite)->get()
            ->map(static fn (Patient $p) => ['id' => (int) $p->id, 'nome' => (string) ($p->contact->name ?? 'Paciente #'.$p->id)])
            ->values()->all();
    }
}
