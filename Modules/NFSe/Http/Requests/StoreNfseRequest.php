<?php

declare(strict_types=1);

namespace Modules\NFSe\Http\Requests;

use App\Support\BR\CodigoDaCidade;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\NFSe\Services\DadosDaObra;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

/**
 * D8.c Security Wave S — FormRequest extraído de NfseController::store (US-NFSE-006).
 *
 * Regras fiscais ABRASF/Município (NFSe Nacional) preservadas integralmente:
 *   - competencia: Y-m (mês/ano fiscal).
 *   - lc116_codigo: código LC 116/2003 (até 5 chars, ex "1.04").
 *   - aliquota_iss: fração 0..1 (ex 0.05 = 5%).
 *   - tomador: nome obrigatório; CNPJ/CPF/email opcionais (depende prefeitura).
 *
 * NÃO relaxar — compliance fiscal. authorize via gate `nfse.emit` (espelhado do
 * `$this->authorize('nfse.emit')` original).
 */
class StoreNfseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('nfse.emit') ?? false;
    }

    /** "Florianópolis/SC" vira o código do IBGE, sempre do estado escrito; o que não for achado fica como veio e a regra recusa. */
    protected function prepareForValidation(): void
    {
        $texto = trim((string) $this->input('municipio_prestacao', ''));
        if ($texto === '' || preg_match('/^\d{7}$/', $texto) || ! preg_match('#^(.+?)\s*[/-]\s*([A-Za-z]{2})$#u', $texto, $m)) {
            return;
        }
        $ibge = CodigoDaCidade::achar($m[2], $m[1]);
        if ($ibge !== null) {
            $this->merge(['municipio_prestacao' => $ibge]);
        }
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return ['obra.cep.regex' => 'O CEP da obra tem 8 números.', 'material_iss.lt' => 'O material não pode chegar ao valor do serviço.', 'material_inss.lt' => 'O material não pode chegar ao valor do serviço.',
            'municipio_prestacao.digits' => 'Cidade do serviço não encontrada. Escreva o nome e o estado, como Florianópolis/SC.'];
    }

    public function rules(): array
    {
        return [
            'competencia'     => ['required', 'date_format:Y-m'],
            'tomador_nome'    => ['required', 'string', 'max:150'],
            'tomador_cnpj'    => ['nullable', 'string'],
            'tomador_cpf'     => ['nullable', 'string'],
            'tomador_email'   => ['nullable', 'email'],
            'descricao'       => ['required', 'string', 'max:2000'],
            'lc116_codigo'    => ['required', 'string', 'max:5'],
            'valor_servicos'  => ['required', 'numeric', 'min:0.01'],
            'aliquota_iss'    => ['required', 'numeric', 'min:0', 'max:1'],
            'iss_retido'      => ['boolean'],
            // Cidade do serviço, quando não é a da empresa: "Cidade/UF" (vira IBGE em prepareForValidation).
            'municipio_prestacao' => ['nullable', 'digits:7', fn (string $campo, mixed $v, \Closure $falha) => CodigoDaCidade::existe($v) || $falha('Cidade do serviço não encontrada. Escreva o nome e o estado, como Florianópolis/SC.')],
            // R-NFSE-003: quem emite declara que o serviço é do art. 30 da Lei 10.833/2003.
            'retencao_federal_sujeito' => ['boolean'],
            // Tier 0: a venda tem de ser da empresa da sessão. Sem o where, o id de uma
            // venda de outra empresa passava e a tela da nota mostrava número, data, total
            // e cliente dela (auditoria NFSe 2026-11-05, lote 0).
            'transaction_id'  => [
                'nullable',
                'integer',
                Rule::exists('transactions', 'id')
                    ->where('business_id', (int) session('user.business_id')),
            ],
            // R-NFSE-006: desdobro nacional escolhido quando o subitem tem mais de um.
            'ctrib_nac'       => ['nullable', 'digits:6'],
            // Leiaute RTC (opcionais; sem eles vale a classificação padrão da empresa).
            'cnbs'              => ['nullable', 'digits:9'],
            'ibscbs_cst'        => ['nullable', 'digits:3'],
            'ibscbs_cclasstrib' => ['nullable', 'digits:6'],
            'ibscbs_cindop'     => ['nullable', 'digits:6'],
            // US-NFSE-025: sessão feita na casa do cliente → cIndOp 030102 só nesta nota.
            'atendimento_domiciliar' => ['nullable', 'boolean'],
            // Só contam com a função da empresa ligada (nfse_inss_irrf e nfse_obra).
            'inss'          => ['nullable', 'in:11,3.5'],
            'irrf'          => ['nullable', 'in:1.5,1'],
            'material_inss' => ['nullable', 'numeric', 'min:0', 'lt:valor_servicos'],
            'material_iss'  => ['nullable', 'numeric', 'min:0', 'lt:valor_servicos'],
            'obra'          => ['nullable', 'array:cno,cep,endereco,numero,bairro'],
            'obra.cno'      => ['nullable', 'string', 'max:30'],
            'obra.cep'      => ['nullable', 'regex:/^\d{5}-?\d{3}$/'],
            'obra.endereco' => ['nullable', 'string', 'max:255'],
            'obra.numero'   => ['nullable', 'string', 'max:60'],
            'obra.bairro'   => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * R-NFSE-006 — o código LC 116 tem de estar na lista de serviços nacional e, se o
     * subitem tem mais de um desdobro, a escolha é obrigatória e precisa ser dele.
     */
    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Validation\Validator $v) {
            if ($v->errors()->hasAny(['lc116_codigo', 'ctrib_nac'])) {
                return;
            }
            $lista = app(\Modules\NfeBrasil\Services\Nfse\ListaServicoNacional::class);
            $lc116 = (string) $this->input('lc116_codigo');
            if ($lista->desdobros($lc116) === []) {
                $v->errors()->add('lc116_codigo', "Código LC 116 {$lc116} não está na lista de serviços nacional.");

                return;
            }
            try {
                $codigo = $lista->resolver($lc116, $this->input('ctrib_nac'));
            } catch (\InvalidArgumentException $e) {
                $v->errors()->add('ctrib_nac', $e->getMessage());

                return;
            }
            if (FuncoesDoFiscal::ligada((int) session('user.business_id'), 'nfse_obra')) {
                foreach (DadosDaObra::problemas($codigo, $this->all()) as $campo => $mensagem) {
                    $v->errors()->add($campo, $mensagem);
                }
            }
        });
    }
}
