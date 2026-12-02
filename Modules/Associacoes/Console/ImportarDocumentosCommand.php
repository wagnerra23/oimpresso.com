<?php

declare(strict_types=1);

namespace Modules\Associacoes\Console;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\DocumentoAssociacao;
use Modules\Associacoes\Services\DocumentosDaAssociacao;

/**
 * Carga dos documentos que as associações já entregaram (estatuto, atas, certidões, ofícios) no
 * dossiê de cada uma — pedido de [W] em 2026-12-02 ("as pastas com todos os documentos que vão
 * precisar ser tratados e guardados no dossiê das associações").
 *
 * Regras, no molde do `associacoes:semear-rede`:
 *  - `--business` e `--autor` obrigatórios: CLI não tem sessão, a empresa vem SEMPRE do parâmetro
 *    (ADR 0093) e o autor precisa ser usuário dessa empresa.
 *  - Sem `--aplicar` é só simulação: lista o que faria e não grava nada.
 *  - O manifesto (JSON) diz sigla, tipo, descrição, validade e o sha256 de cada arquivo; o arquivo
 *    fica em `--pasta` com o nome `<sha256>.<extensão>` e o sha256 é conferido antes de gravar.
 *  - Só grava em associação que JÁ existe nessa empresa (pela sigla). Não cria associação.
 *  - Idempotente: documento ativo com a mesma associação, tipo e descrição é pulado.
 *  - Passa pelo mesmo serviço da tela ({@see DocumentosDaAssociacao::anexar}): mesmos tipos, mesmos
 *    formatos (PDF ou foto), mesmo limite de 10 MB e a ata da diretoria fecha a pendência.
 */
class ImportarDocumentosCommand extends Command
{
    protected $signature = 'associacoes:importar-documentos
        {--business= : ID da empresa onde a associação está cadastrada (obrigatório)}
        {--autor= : ID do usuário que fica como quem enviou (obrigatório, da mesma empresa)}
        {--manifesto= : caminho do manifesto JSON}
        {--pasta= : pasta com os arquivos nomeados pelo sha256}
        {--sigla= : só esta associação (opcional)}
        {--aplicar : grava de verdade; sem isto é só simulação}';

    protected $description = 'Associações: carrega no dossiê os documentos já entregues (simulação por padrão)';

    public function handle(DocumentosDaAssociacao $documentos, ContextoEmpresa $contexto): int
    {
        $biz = (int) $this->option('business');
        $autor = (int) $this->option('autor');
        $manifesto = (string) $this->option('manifesto');
        $pasta = rtrim((string) $this->option('pasta'), '/\\');

        if ($biz <= 0 || $autor <= 0) {
            $this->error('Informe --business=<id da empresa> e --autor=<id do usuário>.');

            return self::FAILURE;
        }
        if (! DB::table('business')->where('id', $biz)->exists()) {
            $this->error("Empresa {$biz} não existe.");

            return self::FAILURE;
        }
        if (! DB::table('users')->where('id', $autor)->where('business_id', $biz)->exists()) {
            $this->error("Usuário {$autor} não é da empresa {$biz}.");

            return self::FAILURE;
        }
        $itens = is_file($manifesto) ? json_decode((string) file_get_contents($manifesto), true) : null;
        if (! is_array($itens) || ! is_dir($pasta)) {
            $this->error('Manifesto ou pasta não encontrados (--manifesto=<json> --pasta=<dir>).');

            return self::FAILURE;
        }

        $aplicar = (bool) $this->option('aplicar');
        $soSigla = $this->option('sigla') ? mb_strtoupper((string) $this->option('sigla')) : null;
        $contexto->definir($biz);
        $this->info(($aplicar ? 'APLICANDO' : 'SIMULAÇÃO (nada será gravado)')." · empresa {$biz}");

        $gravados = 0;
        $pulados = 0;
        foreach ($itens as $i) {
            $sigla = mb_strtoupper((string) ($i['sigla'] ?? ''));
            if ($soSigla !== null && $sigla !== $soSigla) {
                continue;
            }
            $tipo = (string) ($i['tipo'] ?? '');
            $descricao = trim((string) ($i['descricao'] ?? ''));
            $rotulo = "{$sigla} · {$tipo} · {$descricao}";

            if (! in_array($tipo, DocumentoAssociacao::TIPOS, true)) {
                $this->warn("  ! {$rotulo} — tipo fora do catálogo, pulado");
                $pulados++;

                continue;
            }
            // SUPERADMIN: CLI sem sessão; a empresa vem do --business e filtra explicitamente.
            $assoc = Associacao::withoutGlobalScopes()->where('business_id', $biz)->where('sigla', $sigla)->first();
            if ($assoc === null) {
                $this->warn("  ! {$rotulo} — associação {$sigla} não está cadastrada nesta empresa, pulado");
                $pulados++;

                continue;
            }
            // SUPERADMIN: CLI sem sessão; empresa e associação filtradas explicitamente abaixo.
            $jaTem = DocumentoAssociacao::withoutGlobalScopes()
                ->where('business_id', $biz)->where('associacao_id', $assoc->id)
                ->where('tipo', $tipo)->where('descricao', $descricao)->whereNull('removido_em')
                ->exists();
            if ($jaTem) {
                $this->line("  = {$rotulo} — já está no dossiê");
                $pulados++;

                continue;
            }
            $sha = strtolower((string) ($i['sha256'] ?? ''));
            $ext = strtolower(pathinfo((string) ($i['arquivo'] ?? ''), PATHINFO_EXTENSION));
            $caminho = "{$pasta}/{$sha}.{$ext}";
            if ($sha === '' || ! is_file($caminho) || hash_file('sha256', $caminho) !== $sha) {
                $this->warn("  ! {$rotulo} — arquivo ausente ou diferente do manifesto, pulado");
                $pulados++;

                continue;
            }
            if (filesize($caminho) > DocumentosDaAssociacao::MAX_KB * 1024) {
                $this->warn("  ! {$rotulo} — arquivo passa de 10 MB, pulado");
                $pulados++;

                continue;
            }

            $this->line("  + {$rotulo}");
            if ($aplicar) {
                $nome = basename(str_replace('\\', '/', (string) $i['arquivo']));
                $mime = mime_content_type($caminho) ?: 'application/octet-stream';
                $documentos->anexar($assoc, [
                    'tipo' => $tipo,
                    'descricao' => $descricao,
                    'validade' => $i['validade'] ?? null,
                ], new UploadedFile($caminho, $nome, $mime, null, true), $autor);
            }
            $gravados++;
        }

        $this->info($aplicar
            ? "{$gravados} documento(s) gravado(s), {$pulados} pulado(s)."
            : "{$gravados} documento(s) seriam gravados, {$pulados} pulado(s). Rode de novo com --aplicar.");

        return self::SUCCESS;
    }
}
