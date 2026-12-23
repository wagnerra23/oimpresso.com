<?php

namespace Modules\Spreadsheet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest pra compartilhar Spreadsheet (SpreadsheetController@postShareSpreadsheet).
 *
 * Campos iguais aos da tela (`AcoesPlanilha.tsx`): `sheet_id` e `share` = { user: [], role: [], todo: [] }.
 * Até 2026-12-23 este request não era usado e pedia `spreadsheet_id`/`shared_with`/`shared_ids`, que
 * ninguém manda (auditoria Spreadsheet, lote 1.3).
 *
 * Multi-tenant Tier 0: aqui só tipo e tamanho. `sheet_id` não leva `exists`: o Controller devolve 404
 * para planilha de outro negócio ou de colega (`planilhaDoDono`), e o id de destinatário de fora do
 * negócio é descartado em `compartilhamentosDoNegocio` (não vira erro, some do pedido).
 */
class ShareSpreadsheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'sheet_id' => ['required', 'integer', 'min:1'],
            'share' => ['nullable', 'array'],
            // Limite de 100 por tipo contra compartilhamento em massa.
            'share.user' => ['nullable', 'array', 'max:100'],
            'share.role' => ['nullable', 'array', 'max:100'],
            'share.todo' => ['nullable', 'array', 'max:100'],
            'share.user.*' => ['integer', 'min:1'],
            'share.role.*' => ['integer', 'min:1'],
            'share.todo.*' => ['integer', 'min:1'],
        ];
    }
}
