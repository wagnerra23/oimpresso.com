<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Contact;
use App\Support\Busca\FiltroDePessoa;
use App\Utils\BusinessUtil;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Clinica\Entities\Consulta;

/**
 * Pacientes da clínica (PR U2 · U2-01/U2-02/U2-04): a lista, a busca por nome, CPF ou telefone e o
 * paciente novo que a recepção cadastra ao marcar. O paciente da clínica é o `contact` da própria
 * clínica (ADR 0466); a clínica é uma empresa, então nada sai dela (ADR 0093).
 *
 * Só dado de cadastro e de agenda — nome, final do celular, final do CPF, próxima consulta. Nada
 * clínico: a mesma lista serve a Recepção.
 */
final class PacientesDaClinica
{
    public function __construct(private readonly BusinessUtil $businessUtil) {}

    /** @return list<array{id: int, nome: string, celular_final: string|null, cpf_final: string|null, proxima: string|null}> */
    public function listar(int $businessId, string $busca = '', int $limite = 200): array
    {
        $q = $this->base($businessId);
        $busca = trim($busca);
        if ($busca !== '') {
            FiltroDePessoa::aplicar($q, $busca);
        }
        $contatos = $q->orderBy('name')->limit($limite)->get(['id', 'name', 'mobile', 'tax_number']);

        $proximas = Consulta::query()->where('business_id', $businessId)->where('situacao', Consulta::MARCADA)
            ->where('inicio', '>=', now()->startOfDay())->whereIn('contact_id', $contatos->pluck('id'))
            ->orderBy('inicio')->get(['contact_id', 'inicio'])->groupBy('contact_id')
            ->map(fn ($l) => Carbon::parse($l->first()->inicio)->format('Y-m-d H:i'));

        return $contatos->map(fn (Contact $c) => [
            'id' => (int) $c->id,
            'nome' => (string) $c->name,
            'celular_final' => FiltroDePessoa::final((string) $c->mobile, 4),
            'cpf_final' => FiltroDePessoa::final((string) $c->tax_number, 2),
            'proxima' => $proximas[(int) $c->id] ?? null,
        ])->values()->all();
    }

    /** Paciente desta clínica? (o id veio da tela; de outra empresa → não). */
    public function existe(int $businessId, int $contactId): bool
    {
        return $this->base($businessId)->whereKey($contactId)->exists();
    }

    /** Paciente novo, cadastrado pela recepção ao marcar (só nome e celular). */
    public function cadastrar(int $businessId, int $userId, string $nome, ?string $celular): int
    {
        // O mesmo código de contato que o cadastro da clínica gera (CriarClinica::paciente).
        $ref = $this->businessUtil->setAndGetReferenceCount('contacts', $businessId);
        $c = new Contact;
        $c->forceFill([
            'business_id' => $businessId, 'type' => 'customer', 'name' => mb_substr(trim($nome), 0, 191), 'mobile' => $celular !== null ? trim($celular) : '',
            'contact_status' => 'active', 'created_by' => $userId, 'credit_limit' => 0,
            'contact_id' => $this->businessUtil->generateReferenceNumber('contacts', $ref, $businessId),
        ])->save();

        return (int) $c->id;
    }

    /** @return Builder<Contact> */
    private function base(int $businessId): Builder
    {
        return Contact::query()->where('business_id', $businessId)->whereIn('type', ['customer', 'both'])
            ->where(fn ($w) => $w->whereNull('is_default')->orWhere('is_default', 0));
    }
}
