<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Utils\ModuleUtil;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Cadastros excluídos nos últimos meses, quem excluiu, e trazer de volta. Lançamento é com `LancamentosApagados`. */
final class Excluidos
{
    public const DIAS = 90;

    /** @var array<string, array{0: class-string<Model>, 1: string, 2: string}> tipo => classe, rótulo, coluna do nome */
    public const TIPOS = [
        'cliente' => [\App\Contact::class, 'Cliente ou fornecedor', 'name'],
        'usuario' => [\App\User::class, 'Usuário', 'username'],
        'marca' => [\App\Brands::class, 'Marca', 'name'],
        'categoria' => [\App\Category::class, 'Categoria', 'name'],
        'unidade' => [\App\Unit::class, 'Unidade', 'actual_name'],
        'imposto' => [\App\TaxRate::class, 'Imposto', 'name'],
        'tabela' => [\App\SellingPriceGroup::class, 'Tabela de preço', 'name'],
        'despesa' => [\App\ExpenseCategory::class, 'Categoria de despesa', 'name'],
        'conta' => [\App\Account::class, 'Conta', 'name'],
    ];

    /** @return array<int, array{tipo: string, rotulo: string, id: int, nome: string, quando: string, quem: string|null}> */
    public function daEmpresa(int $businessId): array
    {
        $lista = [];
        foreach (self::TIPOS as $tipo => [$classe, $rotulo, $nome]) {
            $linhas = $classe::onlyTrashed()->where('business_id', $businessId)->where('deleted_at', '>=', now()->subDays(self::DIAS))
                ->orderByDesc('deleted_at')->limit(50)->get(['id', $nome, 'deleted_at']);
            $quem = DB::table('activity_log as a')->join('users as u', 'u.id', '=', 'a.causer_id')->where('a.business_id', $businessId)
                ->where('a.subject_type', $classe)->whereIn('a.subject_id', $linhas->pluck('id'))
                ->whereIn('a.description', ['excluido', 'deleted', 'contact_deleted', 'usuario_excluido'])->orderBy('a.id')
                ->get(['a.subject_id', 'u.first_name', 'u.last_name'])->mapWithKeys(fn ($l) => [$l->subject_id => trim($l->first_name.' '.$l->last_name)]);
            foreach ($linhas as $l) {
                $lista[] = ['tipo' => $tipo, 'rotulo' => $rotulo, 'id' => (int) $l->getKey(), 'nome' => (string) $l->getAttribute($nome),
                    'quando' => (string) $l->getAttribute('deleted_at'), 'quem' => $quem[$l->getKey()] ?? null];
            }
        }
        usort($lista, fn ($a, $b) => strcmp($b['quando'], $a['quando']));

        return array_slice($lista, 0, 200);
    }

    /** Mensagem quando não dá; null quando voltou. */
    public function trazerDeVolta(int $businessId, string $tipo, int $id): ?string
    {
        [$classe, , $nome] = self::TIPOS[$tipo];

        return DB::transaction(function () use ($businessId, $tipo, $id, $classe, $nome): ?string {
            /** @var Model $r */
            $r = $classe::onlyTrashed()->where('business_id', $businessId)->lockForUpdate()->findOrFail($id);
            if ($tipo === 'usuario') {
                if (DB::table('users')->where('username', $r->getAttribute('username'))->whereNull('deleted_at')->exists()) {
                    return 'Outra pessoa já usa este nome de usuário.';
                }
                if (! app(ModuleUtil::class)->isQuotaAvailable('users', $businessId)) {
                    return 'O plano da empresa não tem mais vaga de usuário.';
                }
                // Volta sem entrar: quem administra confere a função e libera.
                $r->setAttribute('allow_login', 0);
                $r->setAttribute('status', 'inactive');
            }
            $r->restore(); // @phpstan-ignore method.notFound (todas as classes de TIPOS usam SoftDeletes)
            app(RegistroDeAcesso::class)->aconteceu($r, 'recuperado', $businessId, ['nome' => (string) $r->getAttribute($nome)]);

            return null;
        });
    }
}
