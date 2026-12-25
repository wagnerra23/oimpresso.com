<?php

declare(strict_types=1);

namespace Modules\Captacao\Services;

use App\Rules\BR\CpfCnpj;
use App\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Arquivos\Entities\Arquivo;
use Modules\Arquivos\Services\ArquivosService;
use Modules\Captacao\Entities\Comprovante;
use Modules\Captacao\Entities\Projeto;

/**
 * Despesas do projeto com comprovante (US-CAPT-004 · ADR 0452 D4, MROSC).
 *
 * Regra do MROSC (Lei 13.019/2014) na entrada: toda despesa tem **nota** (número da nota fiscal
 * ou do recibo), **comprovante** (o arquivo, guardado pelo `Modules/Arquivos` — ADR 0123) e o
 * **item do plano de trabalho** que ela executa, do mesmo projeto. A data de pagamento fica dentro
 * do período de execução, quando ele está gravado. Fornecedor é texto, com CNPJ opcional (D8: sem
 * CPF). A empresa vem do PROJETO (conferido antes), nunca do corpo do request.
 *
 * Despesa não se apaga: `retirar()` grava quando, quem e o motivo; o arquivo continua guardado.
 */
final class DespesasDoProjeto
{
    public const MIMES = [
        'image/jpeg' => 'foto',
        'image/png' => 'foto',
        'image/webp' => 'foto',
        'application/pdf' => 'pdf',
    ];

    public const MAX_KB = 10240;

    public function __construct(private ArquivosService $arquivos) {}

    /** @return array<string, mixed> */
    public static function regras(Projeto $projeto): array
    {
        $pago = ['required', 'date', 'before_or_equal:today'];
        if ($projeto->execucao_inicio !== null) {
            $pago[] = 'after_or_equal:'.$projeto->execucao_inicio->toDateString();
        }
        if ($projeto->execucao_fim !== null) {
            $pago[] = 'before_or_equal:'.$projeto->execucao_fim->toDateString();
        }

        return [
            // Item do plano: do MESMO projeto e da mesma empresa, fora da lista não vale.
            'plano_item_id' => ['required', 'integer', Rule::exists('captacao_plano_itens', 'id')
                ->where('business_id', (int) $projeto->business_id)->where('projeto_id', (int) $projeto->id)->whereNull('removido_em')],
            'descricao' => ['required', 'string', 'min:3', 'max:255'],
            'rubrica' => ['nullable', 'string', 'max:120'],
            'numero_nota' => ['required', 'string', 'max:60', 'regex:/\S/'],
            'fornecedor' => ['required', 'string', 'min:2', 'max:191'],
            'fornecedor_cnpj' => ['nullable', 'string', 'max:18',
                'regex:/^[0-9A-Z]{2}\.?[0-9A-Z]{3}\.?[0-9A-Z]{3}\/?[0-9A-Z]{4}-?[0-9]{2}$/', new CpfCnpj()],
            'valor' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'pago_em' => $pago,
            'arquivo' => ['bail', 'required', 'file', 'mimes:jpg,jpeg,png,webp,pdf',
                'mimetypes:'.implode(',', array_keys(self::MIMES)), 'max:'.self::MAX_KB],
        ];
    }

    /** @return array<string, string> */
    public static function mensagens(): array
    {
        return [
            'plano_item_id.required' => 'Escolha o item do plano de trabalho que esta despesa executa.',
            'plano_item_id.exists' => 'Escolha um item do plano de trabalho deste projeto.',
            'descricao.required' => 'Descreva a despesa.',
            'descricao.min' => 'Descreva a despesa.',
            'numero_nota.required' => 'Informe o número da nota fiscal ou do recibo.',
            'numero_nota.regex' => 'Informe o número da nota fiscal ou do recibo.',
            'fornecedor.required' => 'Informe quem recebeu o pagamento.',
            'fornecedor_cnpj.regex' => 'CNPJ inválido. Deixe vazio se não tiver.',
            'valor.required' => 'Informe o valor.',
            'valor.gt' => 'O valor precisa ser maior que zero.',
            'pago_em.required' => 'Informe quando a despesa foi paga.',
            'pago_em.before_or_equal' => 'A despesa precisa estar paga até hoje e dentro do período de execução do projeto.',
            'pago_em.after_or_equal' => 'A despesa precisa estar dentro do período de execução do projeto.',
            'arquivo.required' => 'Anexe o comprovante: PDF ou foto da nota.',
            'arquivo.mimes' => 'Use PDF, ou foto JPG, PNG ou WebP.',
            'arquivo.mimetypes' => 'Use PDF, ou foto JPG, PNG ou WebP.',
            'arquivo.max' => 'O arquivo passa de 10 MB.',
        ];
    }

    /** @param array<string, mixed> $dados validados por regras() */
    public function lancar(Projeto $projeto, array $dados, UploadedFile $arquivo): Comprovante
    {
        $texto = static fn ($v) => isset($v) && trim((string) $v) !== '' ? trim((string) $v) : null;

        return DB::transaction(function () use ($projeto, $dados, $arquivo, $texto) {
            // Uma despesa por vez no projeto: a mesma nota mandada duas vezes entra uma só.
            $atual = Projeto::withoutGlobalScopes() // SUPERADMIN: filtro de empresa explícito.
                ->where('business_id', (int) $projeto->business_id)->whereKey((int) $projeto->id)->lockForUpdate()->firstOrFail();
            if ($atual->prestacao_entregue_em !== null) {
                throw ValidationException::withMessages(['pago_em' => 'A prestação de contas já foi entregue: reabra a prestação antes de lançar despesa.']);
            }
            $this->recusarNotaRepetida($projeto, $dados);
            $despesa = Comprovante::query()->create([
                'business_id' => (int) $projeto->business_id,
                'projeto_id' => (int) $projeto->id,
                'plano_item_id' => (int) $dados['plano_item_id'],
                'descricao' => trim((string) $dados['descricao']),
                'rubrica' => $texto($dados['rubrica'] ?? null),
                'numero_nota' => trim((string) $dados['numero_nota']),
                'fornecedor' => trim((string) $dados['fornecedor']),
                'fornecedor_cnpj' => $texto($dados['fornecedor_cnpj'] ?? null),
                'valor' => $dados['valor'],
                'pago_em' => $dados['pago_em'],
            ]);
            $salvo = $this->arquivos->attachNoNegocio($despesa, $arquivo, (int) $projeto->business_id);
            $despesa->forceFill(['arquivo_id' => (int) $salvo->id])->save();

            return $despesa;
        });
    }

    /**
     * A mesma nota do mesmo fornecedor só entra uma vez no projeto. Nota paga em partes ou dividida
     * entre itens do plano é outra coisa: valor ou item diferente passa.
     *
     * @param array<string, mixed> $dados
     */
    private function recusarNotaRepetida(Projeto $projeto, array $dados): void
    {
        $so = static fn ($v) => mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $v));
        $cnpj = $so($dados['fornecedor_cnpj'] ?? '');
        $repetida = Comprovante::withoutGlobalScopes() // SUPERADMIN: filtro de empresa explícito.
            ->where('business_id', (int) $projeto->business_id)->where('projeto_id', (int) $projeto->id)
            ->whereNull('removido_em')->where('plano_item_id', (int) $dados['plano_item_id'])
            ->whereDate('pago_em', substr((string) $dados['pago_em'], 0, 10))->lockForUpdate()
            ->get(['id', 'numero_nota', 'fornecedor', 'fornecedor_cnpj', 'valor'])
            ->first(fn (Comprovante $c) => ltrim($so($c->numero_nota), '0') === ltrim($so($dados['numero_nota']), '0')
                && ($so($c->fornecedor) === $so($dados['fornecedor']) || ($cnpj !== '' && $so($c->fornecedor_cnpj) === $cnpj))
                && round((float) $c->valor, 2) === round((float) $dados['valor'], 2));
        if ($repetida !== null) {
            throw ValidationException::withMessages(['numero_nota' => 'Esta nota deste fornecedor já foi lançada neste projeto, com o mesmo valor e a mesma data.']);
        }
    }

    /** Tira da lista sem apagar. Já retirada: não muda quem nem quando (devolve false). */
    public function retirar(Comprovante $despesa, User $autor, string $motivo): bool
    {
        if ($despesa->removido_em !== null) {
            return false;
        }
        if (Projeto::withoutGlobalScopes()->where('business_id', (int) $despesa->business_id) // SUPERADMIN: filtro de empresa explícito.
            ->whereKey((int) $despesa->projeto_id)->whereNotNull('prestacao_entregue_em')->exists()) {
            throw ValidationException::withMessages(['motivo' => 'A prestação de contas já foi entregue: reabra a prestação antes de tirar despesa.']);
        }
        $despesa->forceFill(['removido_em' => now(), 'removido_por' => (int) $autor->id, 'removido_motivo' => $motivo])->save();

        return true;
    }

    /** O arquivo do comprovante, filtrado pela empresa da despesa além do escopo do Arquivo. */
    public function arquivo(Comprovante $despesa): ?Arquivo
    {
        if ($despesa->arquivo_id === null) {
            return null;
        }
        /** @var ?Arquivo $a */
        $a = Arquivo::withoutGlobalScope('business_id') // SUPERADMIN: filtro de empresa explícito abaixo.
            ->whereKey((int) $despesa->arquivo_id)
            ->where('business_id', (int) $despesa->business_id)
            ->where('arquivable_type', Comprovante::class)
            ->where('arquivable_id', (int) $despesa->id)
            ->first();

        return ($a !== null && isset(self::MIMES[(string) $a->mime_type]) && $a->temConteudo()) ? $a : null;
    }
}