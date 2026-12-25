<?php

namespace Modules\Ponto\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Importacao AFD/AFDT — historico de processamento por business.
 *
 * Wave 18 D1 — Multi-tenant Tier 0 IRREVOGAVEL ([ADR 0093]):
 * trait HasBusinessScope aplica global scope automatico por business_id.
 * Cross-tenant leak permitiria ver arquivos/erros de outras empresas.
 */
class Importacao extends Model
{
    use HasBusinessScope;

    protected $table = 'ponto_importacoes';

    protected $fillable = [
        'business_id', 'tipo', 'nome_arquivo', 'arquivo_path',
        'hash_arquivo', 'tamanho_bytes', 'estado',
        'linhas_total', 'linhas_processadas', 'linhas_sucesso', 'linhas_erro',
        'erros_amostra', 'log', 'usuario_id',
        'iniciado_em', 'concluido_em',
    ];

    protected $casts = [
        'erros_amostra' => 'array',
        'iniciado_em'   => 'datetime',
        'concluido_em'  => 'datetime',
    ];

    /**
     * Disco do arquivo original do AFD — PRIVADO (LGPD Art. 46: o AFD traz CPF/PIS e as
     * batidas de todos os colaboradores). Nunca o `local`: neste app ele aponta para
     * `public_path('uploads')`, servido direto pelo webserver. Download só pela rota
     * autenticada `ponto.importacoes.original` (UC-IMPCRE-04).
     */
    public static function discoPrivado(): string
    {
        return (string) config('pontowr2.importacoes.afd_disk', 'arquivos');
    }

    /**
     * Onde o arquivo DESTA importação está. O `local` só responde para arquivo antigo que
     * ainda não passou pelo `ponto:afd-mover-privado` — leitura de transição, nunca escrita.
     */
    public function discoDoArquivo(): string
    {
        $privado = self::discoPrivado();
        if (Storage::disk($privado)->exists($this->arquivo_path) || ! Storage::disk('local')->exists($this->arquivo_path)) {
            return $privado;
        }

        return 'local';
    }

    /** Caminho no sistema de arquivos — o parser lê linha a linha com fopen. */
    public function caminhoAbsoluto(): string
    {
        // `ponto:importar-afd` grava o caminho absoluto que recebeu na linha de comando.
        if (str_starts_with((string) $this->arquivo_path, '/') && is_file((string) $this->arquivo_path)) {
            return (string) $this->arquivo_path;
        }

        return Storage::disk($this->discoDoArquivo())->path($this->arquivo_path);
    }

    public const ESTADO_PENDENTE             = 'PENDENTE';
    public const ESTADO_PROCESSANDO          = 'PROCESSANDO';
    public const ESTADO_CONCLUIDA            = 'CONCLUIDA';
    public const ESTADO_CONCLUIDA_COM_ERROS  = 'CONCLUIDA_COM_ERROS';
    public const ESTADO_FALHOU               = 'FALHOU';

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(config('pontowr2.ultimatepos.user_model'), 'usuario_id');
    }

    public function percentualProgresso(): int
    {
        if ($this->linhas_total == 0) return 0;
        return (int) round(($this->linhas_processadas / $this->linhas_total) * 100);
    }

    /**
     * O que dizer ao usuário logo depois do upload, pelo estado REAL da importação.
     *
     * Com a fila sync (Hostinger, sem worker), o job roda dentro do próprio request:
     * quando o redirect sai, a importação já terminou. Dizer "enfileirado" era falso.
     * Com fila assíncrona o estado ainda é PENDENTE/PROCESSANDO, e aí a frase é verdade.
     *
     * @return array{0: 'success'|'error', 1: string} chave do flash e mensagem
     */
    public function mensagemDoResultado(): array
    {
        $ok  = (int) ($this->linhas_sucesso ?? 0);
        $err = (int) ($this->linhas_erro ?? 0);

        return match ($this->estado) {
            self::ESTADO_CONCLUIDA => ['success', "Arquivo importado: {$ok} linha(s) processada(s) sem erro."],
            self::ESTADO_CONCLUIDA_COM_ERROS => ['error', "Arquivo importado com erros: {$ok} linha(s) aceita(s) e {$err} com erro. Veja o log abaixo."],
            self::ESTADO_FALHOU => ['error', 'A importação falhou e nenhuma marcação foi confirmada. Veja o log abaixo.'],
            default => ['success', 'Arquivo recebido. O processamento roda em segundo plano; esta página mostra o andamento.'],
        };
    }
}
