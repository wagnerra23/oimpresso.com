<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;

/**
 * Carteirinha digital do associado com QR conferível (C2 · US-ASSOC-027).
 *
 * O QR leva um CÓDIGO assinado, não dado pessoal: `<payload>.<assinatura>`, com
 * payload = base64url(json{b: business_id, a: associada_id}) e assinatura = 32 primeiros hex do
 * HMAC-SHA256 com prefixo próprio (`associacoes-carteirinha|`), então nem o token do portal nem o
 * do Fisio valem aqui. Quem confere abre `/associacoes/carteirinha/{codigo}`:
 *
 *  - de fora (qualquer pessoa): só "válida/não válida", a associação, as iniciais e desde quando;
 *  - logado na empresa da associação, com `associacoes.access`: também o nome completo
 *    ("conferida pela associação").
 *
 * A validade é lida na hora: associada desligada, empresa sem o pacote ou código adulterado
 * dão o mesmo "não confere". O business vem assinado no código, nunca de parâmetro (ADR 0093).
 */
final class CarteirinhaConferivel
{
    public function __construct(private readonly AssociacoesAcesso $acesso) {}

    public function codigo(Associada $associada): string
    {
        $payload = $this->b64(json_encode(['b' => (int) $associada->business_id, 'a' => (int) $associada->id], JSON_THROW_ON_ERROR));

        return $payload.'.'.$this->assinar($payload);
    }

    /** Endereço que o QR abre: o mesmo site do link do portal (config `associacoes.portal.url_base`). */
    public function url(Associada $associada): string
    {
        $base = rtrim((string) config('associacoes.portal.url_base', ''), '/');

        return ($base !== '' ? $base : rtrim((string) config('app.url'), '/')).'/associacoes/carteirinha/'.$this->codigo($associada);
    }

    /** Número que aparece na carteirinha (não é documento oficial; a CIPF é da FCEE). */
    public static function numero(Associada $associada): string
    {
        return sprintf('%04d-%06d', (int) $associada->associacao_id, (int) $associada->id);
    }

    /** Iniciais do nome, para quem confere de fora não ler o nome inteiro. */
    public static function iniciais(?string $nome): string
    {
        $partes = preg_split('/\s+/u', trim((string) $nome)) ?: [];
        $letras = array_map(static fn (string $p) => mb_strtoupper(mb_substr($p, 0, 1)).'.', array_filter($partes, static fn (string $p) => $p !== ''));

        return implode(' ', $letras);
    }

    /**
     * QR como imagem SVG pronta para `<img src>` (data URI). Gera com o chillerlan/php-qrcode (PHP puro,
     * já no composer.lock) e, se faltar, com o milon/barcode dos documentos do Fisio. SVG não depende de GD
     * nem de pasta de gravação. Null se os dois falharem: a carteirinha mostra o código para digitar.
     */
    public function qr(string $url): ?string
    {
        try {
            if (class_exists(\chillerlan\QRCode\QRCode::class)) {
                $uri = (new \chillerlan\QRCode\QRCode())->render($url);
                if (str_starts_with($uri, 'data:image/svg+xml;base64,')) {
                    return $uri;
                }
            }
            $svg = (new \Milon\Barcode\DNS2D())->getBarcodeSVG($url, 'QRCODE', 4, 4);

            return str_contains($svg, '<svg') ? 'data:image/svg+xml;base64,'.base64_encode($svg) : null;
        } catch (\Throwable $e) {
            // Sem dado pessoal no log: só a classe e a mensagem do gerador.
            \Illuminate\Support\Facades\Log::warning('[associacoes.carteirinha] QR não gerado: '.$e::class.' '.$e->getMessage());

            return null;
        }
    }

    /**
     * Confere o código. Null para qualquer falha (formato, assinatura, associada desligada ou de
     * outra empresa, empresa sem o pacote): quem chama mostra o mesmo "não confere".
     *
     * @return array{business_id: int, associada: Associada, associacao: string, nome: string}|null
     */
    public function conferir(string $codigo): ?array
    {
        $partes = explode('.', $codigo);
        if (count($partes) !== 2 || $partes[0] === '' || ! preg_match('/^[a-f0-9]{32}$/', $partes[1])) {
            return null;
        }
        if (! hash_equals($this->assinar($partes[0]), $partes[1])) {
            return null;
        }
        $json = base64_decode(strtr($partes[0], '-_', '+/'), true);
        $dados = $json === false ? null : json_decode($json, true);
        if (! is_array($dados) || ! is_int($dados['b'] ?? null) || ! is_int($dados['a'] ?? null)) {
            return null;
        }
        $biz = $dados['b'];

        $associada = Associada::withoutGlobalScopes() // SUPERADMIN: rota pública; o business vem assinado no código.
            ->where('business_id', $biz)
            ->whereKey($dados['a'])
            ->where('situacao', 'ativa')
            ->first();
        if ($associada === null || ! $this->acesso->pacoteAtivo($biz) || $this->vencidaPorAtraso($associada)) {
            return null;
        }

        $associacao = (string) Associacao::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business do código.
            ->where('business_id', $biz)
            ->whereKey($associada->associacao_id)
            ->value('nome');
        $nome = (string) DB::table('contacts')->where('business_id', $biz)->where('id', $associada->contact_id)->value('name');

        return ['business_id' => $biz, 'associada' => $associada, 'associacao' => $associacao, 'nome' => $nome];
    }

    /** Regra da associação (desligada por padrão): com N mensalidades atrasadas a carteirinha deixa de valer até pagar. */
    public function vencidaPorAtraso(Associada $associada): bool
    {
        $f = app(\App\Services\Funcoes\FuncoesDaEmpresa::class);
        $biz = (int) $associada->business_id;

        return $f->ligada($biz, 'associacoes', 'carteirinha_em_dia')
            && app(MensalidadesDaAssociada::class)->situacao($associada)['meses'] >= (int) $f->ajuste($biz, 'associacoes', 'carteirinha_em_dia', 'meses');
    }

    private function assinar(string $payload): string
    {
        return substr(hash_hmac('sha256', 'associacoes-carteirinha|'.$payload, (string) config('app.key')), 0, 32);
    }

    private function b64(string $bruto): string
    {
        return rtrim(strtr(base64_encode($bruto), '+/', '-_'), '=');
    }
}
