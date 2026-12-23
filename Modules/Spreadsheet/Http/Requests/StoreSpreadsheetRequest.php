<?php

namespace Modules\Spreadsheet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest pra criar/importar Spreadsheet (SpreadsheetController@store).
 *
 * Wave 10 D8 — extraido de SpreadsheetController@store que pegava direto via $request->input(...).
 * Endpoint aceita payload sheet_data (JSON serializado da planilha) — sem limite vira DDoS vector.
 *
 * Multi-tenant: business_id e injetado pelo Controller a partir da session(), nunca pelo cliente.
 * `folder_id` só vale para pasta de planilha do negócio da sessão (`exists` escopado, lote 1.3).
 */
class StoreSpreadsheetRequest extends FormRequest
{
    /** 1 MiB do conteúdo serializado, venha ele como string JSON (a tela) ou como array. */
    public const LIMITE_SHEET_DATA = 1048576;

    public static function regraTamanhoSheetData(): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) {
            if ($value === null) {
                return;
            }
            if (! is_string($value) && ! is_array($value)) {
                $fail('Conteúdo da planilha inválido.');

                return;
            }
            $tamanho = is_string($value) ? strlen($value) : strlen((string) json_encode($value));
            if ($tamanho > self::LIMITE_SHEET_DATA) {
                $fail('A planilha passou do limite de 1 MB.');
            }
        };
    }

    public function authorize(): bool
    {
        // RBAC granular fica no Controller (permission spreadsheet_module + create.spreadsheet).
        // Aqui so confirmamos sessao autenticada.
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:191'],
            // sheet_data e JSON serializado de toda a planilha — limite generoso mas finito
            // (1MB) pra evitar payload bomb que estoura MySQL TEXT/JSON column.
            'sheet_data' => ['nullable', self::regraTamanhoSheetData()],
            'folder_id' => ['nullable', 'integer', Rule::exists('categories', 'id')
                ->where('business_id', (int) $this->session()->get('user.business_id'))
                ->where('category_type', 'spreadsheet')],
        ];
    }
}
