<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Acesso\RegrasDaPlataforma;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Regras do sistema inteiro, no fim de /situacao. Só a equipe da plataforma. */
final class RegrasDaPlataformaController extends Controller
{
    public function salvar(Request $request, RegrasDaPlataforma $regras): RedirectResponse
    {
        abort_unless($request->user()->can('superadmin'), 403);
        $dados = $request->validate([
            'senha_em_todo_cadastro' => 'required|boolean',
            'pacote_confere_dependencia' => 'required|boolean',
            'pagina_de_situacao' => 'required|boolean',
            'conector_por_minuto_empresa' => ['required', 'integer', 'max:6000', $this->zeroOuDe(60)],
            'guardar_auditoria_meses' => ['required', 'integer', 'max:120', $this->zeroOuDe(12)],
            'fila_em_rodizio' => 'sometimes|required|boolean',
            'guarda_apos_contrato_dias' => ['sometimes', 'required', 'integer', 'max:3650', $this->zeroOuDe(\App\Services\Acesso\GuardaDosDados::MINIMO_DIAS)],
            'app_versao_minima' => ['present', 'nullable', 'string', 'max:20', 'regex:/^\d+(\.\d+){0,3}$/'],
        ], ['app_versao_minima.regex' => 'Escreva a versão com números e pontos, como 2.3.0.']);

        $regras->salvar($request->user(), [
            'senha_em_todo_cadastro' => (bool) $dados['senha_em_todo_cadastro'],
            'pacote_confere_dependencia' => (bool) $dados['pacote_confere_dependencia'],
            'pagina_de_situacao' => (bool) $dados['pagina_de_situacao'],
            'conector_por_minuto_empresa' => (int) $dados['conector_por_minuto_empresa'],
            'guardar_auditoria_meses' => (int) $dados['guardar_auditoria_meses'],
            'app_versao_minima' => (string) ($dados['app_versao_minima'] ?? ''),
        ] + (isset($dados['fila_em_rodizio']) ? ['fila_em_rodizio' => (bool) $dados['fila_em_rodizio']] : [])
            + (isset($dados['guarda_apos_contrato_dias']) ? ['guarda_apos_contrato_dias' => (int) $dados['guarda_apos_contrato_dias']] : []));

        return back();
    }

    private function zeroOuDe(int $minimo): \Closure
    {
        return function (string $campo, mixed $valor, \Closure $falha) use ($minimo): void {
            if ((int) $valor !== 0 && (int) $valor < $minimo) {
                $falha("Use 0 para não ter limite, ou de {$minimo} para cima.");
            }
        };
    }
}
