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
    public function listar(int $businessId, string $busca = '', int $limite = 200, int $pagina = 1): array
    {
        $contatos = $this->filtrados($businessId, $busca)->orderBy('name')->orderBy('id')->forPage($pagina, $limite)->get(['id', 'name', 'mobile', 'tax_number']);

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

    /** @return array{pagina: int, paginas: int, total: int} */
    public function paginas(int $businessId, string $busca, int $limite, int $pagina): array
    {
        $total = $this->filtrados($businessId, $busca)->count();

        return ['pagina' => $pagina, 'paginas' => max(1, (int) ceil($total / $limite)), 'total' => $total];
    }

    /** @return Builder<Contact> */
    private function filtrados(int $businessId, string $busca): Builder
    {
        $q = $this->base($businessId);
        if (trim($busca) !== '') {
            FiltroDePessoa::aplicar($q, trim($busca));
        }

        return $q;
    }

    /** Paciente desta clínica? (o id veio da tela; de outra empresa → não). */
    public function existe(int $businessId, int $contactId): bool
    {
        return $this->base($businessId)->whereKey($contactId)->exists();
    }

    /**
     * Paciente novo, cadastrado pela recepção ao marcar (só nome e celular). O mesmo nome com o mesmo
     * celular é a mesma pessoa: devolve a ficha que já existe em vez de abrir outra. Nome diferente no
     * mesmo celular é outra pessoa da família.
     */
    public function cadastrar(int $businessId, int $userId, string $nome, ?string $celular): int
    {
        $finais = mb_substr((string) preg_replace('/\D+/', '', (string) $celular), -8);
        if (mb_strlen($finais) === 8) {
            $igual = static fn (string $n) => trim((string) preg_replace('/\s+/', ' ', mb_strtolower(\Illuminate\Support\Str::ascii($n))));
            $existente = $this->base($businessId)->where('mobile', 'like', '%'.mb_substr($finais, -4))->orderBy('id')->get(['id', 'name', 'mobile'])
                ->first(fn (Contact $c) => mb_substr((string) preg_replace('/\D+/', '', (string) $c->mobile), -8) === $finais && $igual((string) $c->name) === $igual($nome));
            if ($existente !== null) {
                return (int) $existente->id;
            }
        }
        // O mesmo código de contato que o cadastro da clínica gera (CriarClinica::paciente).
        $ref = $this->businessUtil->setAndGetReferenceCount('contacts', $businessId);
        $c = new Contact;
        $c->forceFill([
            'business_id' => $businessId, 'type' => 'customer', 'contact_type' => 'person', 'name' => mb_substr(trim($nome), 0, 191), 'mobile' => $celular !== null ? trim($celular) : '',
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
