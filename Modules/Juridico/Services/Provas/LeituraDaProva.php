<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Provas;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Jobs\LerProvaPorOcr;
use Modules\Juridico\Services\RegistroDeAcesso;
use Throwable;

/**
 * Leitura das provas do caso do escritório por OCR e a conferência do advogado (US-JURIDICO-016 · ADR 0468 D5).
 *
 *  - Liga e desliga por `juridico.ocr.ligado` (ligada por decisão [W] em 2026-12-03). Desligada, a prova fica `pendente` e o advogado confere
 *    abrindo o original (a conferência não depende da IA).
 *  - Só manda o documento a provedor da lista `juridico.ocr.provedores_sem_treino` (contrato de não treinar com o
 *    conteúdo), como no Fisio. Fora da lista, a leitura falha antes de enviar o arquivo.
 *  - Roda em fila ({@see LerProvaPorOcr}, 2 minutos), até `juridico.ocr.max_paginas` páginas (10).
 *  - O resultado é RASCUNHO: `leitura = lida`, texto em `texto_lido` (cast `encrypted` do model) e a sugestão
 *    (tipo, data, especialidade, CID, trechos) em `sugestao`, cifrada aqui. Só vira prova conferida quando o advogado
 *    aceita ({@see conferir}). O dossiê usa {@see textoParaDossie}, que devolve null para tudo que não é `conferida`.
 *  - Toda leitura do documento (pela máquina ou pelo advogado) grava em jr_acessos, só com ids.
 */
final class LeituraDaProva
{
    public function __construct(private readonly RegistroDeAcesso $registro) {}

    public function ligada(): bool
    {
        return (bool) config('juridico.ocr.ligado', false);
    }

    /** O provedor que vai responder está na lista dos que não treinam com o conteúdo? */
    public function provedorPermitido(LeitorDeProvaAgent $agente): bool
    {
        $provedor = $agente->provider() ?? (string) config('ai.default');

        return in_array($provedor, (array) config('juridico.ocr.provedores_sem_treino', []), true);
    }

    /** Põe a prova na fila de leitura se a leitura estiver ligada. Devolve se enfileirou. */
    public function enfileirar(Prova $prova): bool
    {
        if (! $this->ligada() || $prova->arquivo === null || $prova->leitura !== 'pendente') {
            return false;
        }
        LerProvaPorOcr::dispatch((int) $prova->business_id, (int) $prova->id);

        return true;
    }

    /** Volta a prova para `pendente` e enfileira de novo (leitura falhou ou o advogado pediu outra). */
    public function lerDeNovo(Prova $prova, Caso $caso, ?Authenticatable $user): void
    {
        if (! $this->ligada()) {
            throw new InvalidArgumentException('A leitura automática está desligada.');
        }
        if ($prova->leitura === 'conferida') {
            throw new InvalidArgumentException('Prova conferida não volta a ser lida.');
        }
        if ($prova->arquivo === null) {
            throw new InvalidArgumentException('Esta prova não tem arquivo para ler.');
        }
        $prova->forceFill(['leitura' => 'pendente', 'lida_em' => null])->save();
        $this->registro->doCaso($caso, $user, 'prova_leitura_pedida', ['prova_id' => (int) $prova->id]);
        $this->enfileirar($prova);
    }

    /**
     * Executada pela fila. A empresa vem do job (nunca da sessão). Não faz nada se a leitura foi desligada no
     * meio, se a prova já saiu de `pendente` ou se não existe nessa empresa.
     */
    public function ler(int $businessId, int $provaId): ?Prova
    {
        if (! $this->ligada()) {
            return null;
        }
        // SUPERADMIN: fila sem sessão; a empresa vem explícita do job e filtra a consulta.
        $prova = Prova::withoutGlobalScopes()->where('business_id', $businessId)->whereKey($provaId)->first();
        if ($prova === null || $prova->leitura !== 'pendente' || $prova->arquivo === null) {
            return null;
        }
        // SUPERADMIN: idem, caso da mesma empresa da prova.
        $caso = Caso::withoutGlobalScopes()->where('business_id', $businessId)->whereKey($prova->caso_id)->firstOrFail();

        $agente = new LeitorDeProvaAgent(array_keys((array) config('juridico.tipos_prova')));
        if (! $this->provedorPermitido($agente)) {
            return $this->falhou($prova, $caso, 'provedor_fora_da_lista');
        }
        $disco = Storage::disk((string) config('juridico.disco'));
        if (! $disco->exists($prova->arquivo)) {
            return $this->falhou($prova, $caso, 'arquivo_ausente');
        }
        $conteudo = (string) $disco->get($prova->arquivo);
        $extensao = strtolower(pathinfo($prova->arquivo, PATHINFO_EXTENSION));
        $paginas = $extensao === 'pdf' ? self::paginasDoPdf($conteudo) : 1;
        if ($paginas > (int) config('juridico.ocr.max_paginas', 10)) {
            return $this->falhou($prova, $caso, 'paginas_demais', $paginas);
        }

        $this->registro->doCaso($caso, null, 'prova_lida_ocr', ['prova_id' => (int) $prova->id, 'paginas' => $paginas]);
        try {
            $anexo = $extensao === 'pdf'
                ? Document::fromString($conteudo, 'application/pdf')
                : Image::fromBase64(base64_encode($conteudo), $extensao === 'png' ? 'image/png' : 'image/jpeg');
            $resposta = $agente->prompt($agente->montarPrompt(), [$anexo]);
            $bruto = [];
            foreach (LeitorDeProvaAgent::CAMPOS as $campo) {
                $bruto[$campo] = $resposta[$campo] ?? null;
            }
        } catch (Throwable $e) {
            report($e);

            return $this->falhou($prova, $caso, 'erro_na_leitura', $paginas);
        }

        $limpo = self::limpar($bruto);
        $prova->forceFill([
            'texto_lido' => $limpo['texto'],
            'leitura' => 'lida',
            'lida_em' => now(),
        ]);
        $this->gravarSugestao($prova, [
            'tipo' => $limpo['tipo'],
            'data' => $limpo['data'],
            'especialidade' => $limpo['especialidade'],
            'cid' => $limpo['cid'],
            'trechos' => $limpo['trechos'],
            'paginas' => $paginas,
            'modelo' => $agente->model(),
        ]);
        $prova->save();

        return $prova;
    }

    /**
     * O advogado confere: grava tipo, data e texto como ele aceitou ou corrigiu. A sugestão da IA fica guardada
     * (para mostrar o que ela disse); a prova passa a `conferida`, com quem e quando.
     *
     * @param  array{tipo: string, data_documento?: string|null, texto?: string|null}  $campos  já validados
     * @return list<string> campos corrigidos em relação ao que estava gravado
     */
    public function conferir(Prova $prova, Caso $caso, array $campos, Authenticatable $user): array
    {
        if ($prova->leitura === 'conferida') {
            throw new InvalidArgumentException('Esta prova já foi conferida.');
        }
        $antes = [
            'tipo' => $prova->tipo,
            'data_documento' => $prova->data_documento?->toDateString(),
            'texto' => $prova->texto_lido,
        ];
        $depois = [
            'tipo' => $campos['tipo'],
            'data_documento' => $campos['data_documento'] ?? null,
            'texto' => array_key_exists('texto', $campos) ? self::texto($campos['texto'], 60000) : $prova->texto_lido,
        ];
        $corrigidos = array_keys(array_filter($depois, fn ($v, $k) => $v !== $antes[$k], ARRAY_FILTER_USE_BOTH));

        $prova->forceFill([
            'tipo' => $depois['tipo'],
            'data_documento' => $depois['data_documento'],
            'texto_lido' => $depois['texto'],
            'leitura' => 'conferida',
            'conferida_por' => (int) $user->getAuthIdentifier(),
            'conferida_em' => now(),
        ])->save();
        $this->registro->doCaso($caso, $user, 'prova_conferida', ['prova_id' => (int) $prova->id, 'corrigidos' => $corrigidos]);

        return $corrigidos;
    }

    /** Texto que pode ir para o dossiê em PDF: só o de prova conferida. Rascunho da IA nunca sai daqui. */
    public static function textoParaDossie(Prova $prova): ?string
    {
        return $prova->leitura === 'conferida' ? $prova->texto_lido : null;
    }

    /**
     * Sugestão da IA, decifrada. Aceita o valor cru (cifrado aqui) ou já convertido, caso o model ganhe o cast
     * `encrypted:array` — os dois formatos são o mesmo (Crypt::encryptString de JSON).
     *
     * @return array<string, mixed>|null
     */
    public function sugestao(Prova $prova): ?array
    {
        $valor = $prova->getAttribute('sugestao');
        if (is_array($valor)) {
            return $valor;
        }
        if (! is_string($valor) || $valor === '') {
            return null;
        }
        try {
            $dados = json_decode(Crypt::decryptString($valor), true);
        } catch (Throwable) {
            return null;
        }

        return is_array($dados) ? $dados : null;
    }

    /** Payload da tela "Prova aberta". */
    public function paraTela(Prova $prova): array
    {
        $tipos = (array) config('juridico.tipos_prova');
        $sugestao = $this->sugestao($prova);
        $texto = $prova->texto_lido;
        $trechos = [];
        foreach ((array) ($sugestao['trechos'] ?? []) as $n => $t) {
            $trechos[] = ['n' => $n + 1, 'rotulo' => (string) $t['rotulo'], 'citacao' => (string) $t['citacao']];
        }

        return [
            'id' => (int) $prova->id,
            'titulo' => $prova->titulo,
            'tipo' => $prova->tipo,
            'tipo_rotulo' => (string) ($tipos[$prova->tipo] ?? $prova->tipo),
            'origem' => $prova->origem,
            'data' => $prova->data_documento?->toDateString(),
            'leitura' => $prova->leitura,
            'tem_arquivo' => $prova->arquivo !== null,
            'sha256' => $prova->sha256,
            'texto' => $texto,
            'sugestao' => $sugestao === null ? null : [
                'tipo' => $sugestao['tipo'] ?? null,
                'tipo_rotulo' => isset($sugestao['tipo']) ? (string) ($tipos[$sugestao['tipo']] ?? $sugestao['tipo']) : null,
                'data' => $sugestao['data'] ?? null,
                'especialidade' => $sugestao['especialidade'] ?? null,
                'cid' => $sugestao['cid'] ?? null,
                'paginas' => $sugestao['paginas'] ?? null,
                'erro' => $sugestao['erro'] ?? null,
                'trechos' => $trechos,
            ],
            'conferida_em' => $prova->conferida_em?->toIso8601String(),
        ];
    }

    /**
     * Normaliza a resposta da IA: só as chaves do schema, texto aparado, vazio vira null, tipo fora do catálogo vira
     * null, data inválida vira null, até 10 trechos — e só trechos cuja citação aparece LITERALMENTE no texto lido
     * (citação inventada não chega ao advogado).
     *
     * @param  array<string, mixed>  $bruto
     * @return array{texto: string|null, tipo: string|null, data: string|null, especialidade: string|null, cid: string|null, trechos: list<array{rotulo: string, citacao: string}>}
     */
    public static function limpar(array $bruto): array
    {
        $texto = self::texto($bruto['texto'] ?? null, 60000);
        $tipo = self::texto($bruto['tipo'] ?? null, 20);
        if ($tipo !== null && ! array_key_exists($tipo, (array) config('juridico.tipos_prova'))) {
            $tipo = null;
        }
        $trechos = [];
        foreach (array_slice(is_array($bruto['trechos'] ?? null) ? $bruto['trechos'] : [], 0, 10) as $t) {
            $rotulo = is_array($t) ? self::texto($t['rotulo'] ?? null, 80) : null;
            $citacao = is_array($t) ? self::texto($t['citacao'] ?? null, 300) : null;
            if ($rotulo === null || $citacao === null || $texto === null || ! str_contains($texto, $citacao)) {
                continue;
            }
            $trechos[] = ['rotulo' => $rotulo, 'citacao' => $citacao];
        }

        return [
            'texto' => $texto,
            'tipo' => $tipo,
            'data' => self::data(self::texto($bruto['data'] ?? null, 40)),
            'especialidade' => self::texto($bruto['especialidade'] ?? null, 80),
            'cid' => self::texto($bruto['cid'] ?? null, 20),
            'trechos' => $trechos,
        ];
    }

    /** AAAA-MM-DD ou dd/mm/aaaa → AAAA-MM-DD; data inexistente ou no futuro → null. */
    public static function data(?string $s): ?string
    {
        if ($s === null) {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m) === 1) {
            [$a, $mes, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})/', $s, $m) === 1) {
            [$d, $mes, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }
        if (! checkdate($mes, $d, $a)) {
            return null;
        }
        $iso = sprintf('%04d-%02d-%02d', $a, $mes, $d);

        return $iso > now()->toDateString() ? null : $iso;
    }

    /** Conta as páginas de um PDF pelos objetos `/Type /Page` (não `/Pages`). Sem objeto, 1. */
    public static function paginasDoPdf(string $conteudo): int
    {
        $n = preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $conteudo);

        return max(1, (int) $n);
    }

    private static function texto(mixed $v, int $max): ?string
    {
        if (! is_scalar($v)) {
            return null;
        }
        $s = trim((string) $v);
        if ($s === '' || in_array(mb_strtolower($s), ['null', 'none', 'n/a', '-', '—'], true)) {
            return null;
        }

        return mb_substr($s, 0, $max);
    }

    private function falhou(Prova $prova, Caso $caso, string $motivo, ?int $paginas = null): Prova
    {
        $prova->forceFill(['leitura' => 'falhou', 'lida_em' => now()]);
        $this->gravarSugestao($prova, ['erro' => $motivo, 'paginas' => $paginas, 'trechos' => []]);
        $prova->save();
        $this->registro->doCaso($caso, null, 'prova_leitura_falhou', ['prova_id' => (int) $prova->id, 'motivo' => $motivo]);

        return $prova;
    }

    /** Cifra a sugestão (dado de saúde). Se o model já tiver o cast `encrypted:array`, entrega o array a ele. */
    private function gravarSugestao(Prova $prova, array $sugestao): void
    {
        $prova->forceFill(['sugestao' => $prova->hasCast('sugestao')
            ? $sugestao
            : Crypt::encryptString((string) json_encode($sugestao, JSON_UNESCAPED_UNICODE))]);
    }
}
