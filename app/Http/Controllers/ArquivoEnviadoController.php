<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Media;
use App\Product;
use App\User;
use App\Variation;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Entrega o que as pessoas enviam (anexo de venda, compra, despesa e pagamento; arquivos de `media`).
 *
 * O servidor web só entrega sozinho as imagens públicas (`public/.htaccess`). O resto chega aqui, e sai
 * para quem é da empresa dona do arquivo. Foto de produto continua aberta: catálogo e loja virtual usam.
 * O que não tem dono conhecido não sai por endereço: cada módulo tem a própria tela de baixar.
 */
final class ArquivoEnviadoController extends Controller
{
    private const DE_VITRINE = [Product::class, Variation::class];

    public function __invoke(Request $request, string $pasta, string $arquivo): BinaryFileResponse
    {
        abort_if($arquivo !== basename($arquivo) || str_starts_with($arquivo, '.'), 404);
        $pessoa = $request->user();

        // Link que o próprio sistema mandou para fora (LinkDeArquivo) vale até o prazo dele.
        $pode = in_array($pasta, ['media', 'documents'], true) && $request->hasValidSignature() || match ($pasta) {
            'media' => $this->media($arquivo, $pessoa),
            'documents' => $this->documento($arquivo, $pessoa),
            default => false,
        };
        if (! $pode && $pessoa === null) {
            throw new AuthenticationException(redirectTo: route('login'));
        }
        $caminho = public_path('uploads/'.$pasta.'/'.$arquivo);
        abort_unless($pode && is_file($caminho), 404);

        $resposta = response()->file($caminho, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
        // Página enviada por alguém não roda no endereço do sistema: baixa em vez de abrir.
        $tipo = $resposta->getFile()->getMimeType().' '.pathinfo($arquivo, PATHINFO_EXTENSION);
        if (preg_match('/html?|svg|xml|javascript/i', $tipo) === 1) {
            $resposta->setContentDisposition('attachment', 'arquivo.'.pathinfo($arquivo, PATHINFO_EXTENSION));
        }

        return $resposta;
    }

    private function media(string $arquivo, ?User $pessoa): bool
    {
        $donos = Media::where('file_name', $arquivo)->get(['business_id', 'model_type', 'model_id']);
        if ($donos->contains(fn (Media $m): bool => in_array($m->model_type, self::DE_VITRINE, true))) {
            return true;
        }
        $da = $donos->where('business_id', $pessoa ? $this->empresa($pessoa) : 0);
        if ($pessoa === null || $da->isEmpty()) {
            return false;
        }
        if (! $this->ehCliente($pessoa)) {
            return true;
        }

        // Quem entra pelo portal do cliente vê a própria foto e o que é das vendas dele.
        return $da->contains(fn (Media $m): bool => ($m->model_type === User::class && (int) $m->model_id === (int) $pessoa->id)
            || ($m->model_type === \App\Transaction::class && DB::table('transactions')->where('id', $m->model_id)->where('contact_id', (int) $pessoa->crm_contact_id)->exists()));
    }

    private function documento(string $arquivo, ?User $pessoa): bool
    {
        if ($pessoa === null) {
            return false;
        }
        $venda = fn ($q) => $q->where('t.business_id', $this->empresa($pessoa))
            ->when($this->ehCliente($pessoa), fn ($q) => $q->where('t.contact_id', (int) $pessoa->crm_contact_id));

        return $venda(DB::table('transactions as t')->where('t.document', $arquivo))->exists()
            || $venda(DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('p.document', $arquivo))->exists()
            || (! $this->ehCliente($pessoa) && DB::table('transaction_payments')->where('business_id', $this->empresa($pessoa))->where('document', $arquivo)->exists());
    }

    private function empresa(User $pessoa): int
    {
        return (int) $pessoa->business_id;
    }

    private function ehCliente(User $pessoa): bool
    {
        return $pessoa->user_type === 'user_customer';
    }
}
