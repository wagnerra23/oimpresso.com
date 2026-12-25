<?php

declare(strict_types=1);

namespace App\Observers;

use App\Services\Acesso\RegistroDeAcesso;
use Illuminate\Database\Eloquent\Model;

/**
 * Cadastro excluído fica na auditoria com quem excluiu e o que ele era. Só os cadastros que não têm
 * registro próprio de exclusão: produto, cliente, venda, compra e usuário já gravam o deles.
 */
final class ExclusaoNaTrilhaObserver
{
    /** @var array<int, class-string<Model>> */
    public const CADASTROS = [
        \App\Account::class, \App\AccountTransaction::class, \App\AccountType::class, \App\Barcode::class,
        \App\Brands::class, \App\CustomerGroup::class, \App\Discount::class, \App\ExpenseCategory::class,
        \App\InvoiceLayout::class, \App\InvoiceScheme::class, \App\Printer::class, \App\TaxRate::class,
        \App\TypesOfService::class, \App\VariationTemplate::class, \App\Warranty::class,
    ];

    public function deleted(Model $registro): void
    {
        try {
            app(RegistroDeAcesso::class)->excluiu($registro);
        } catch (\Throwable $e) {
            report($e); // a exclusão já valeu: a falha do registro não vira erro para a pessoa
        }
    }
}
