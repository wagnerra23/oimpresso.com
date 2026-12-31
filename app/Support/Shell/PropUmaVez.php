<?php

namespace App\Support\Shell;

use Closure;
use Illuminate\Http\Request;
use Inertia\OnceProp;
use Inertia\Support\Header;

/**
 * Parte do shell que o navegador guarda de uma tela para outra (UC-SHELL-39): o menu, o menu por ramo e as abas.
 *
 * A chave é a impressão do próprio conteúdo. O servidor monta a parte a cada pedido e só deixa de MANDAR quando o que
 * montou é igual ao que o navegador já tem. Troca de empresa, de pessoa, de permissão, de módulo ou de contagem muda o
 * conteúdo, muda a chave e a parte vai inteira: não há prazo nem lista do que invalida o menu para alguém esquecer.
 */
final class PropUmaVez extends OnceProp
{
    private bool $montada = false;

    private mixed $valor = null;

    private ?string $chave = null;

    public function __construct(private readonly string $nome, private readonly Request $pedido, private readonly Closure $montar)
    {
        parent::__construct($montar);
    }

    /** Monta uma vez por pedido, e só na hora de responder: antes disso o AdminSidebarMenu ainda não rodou. */
    public function __invoke()
    {
        if (! $this->montada) {
            $this->valor = ($this->montar)();
            $this->montada = true;
        }

        return $this->valor;
    }

    public function getKey(): ?string
    {
        return $this->chave ??= $this->nome.'-'.substr(hash('sha256', (string) json_encode($this(), JSON_PARTIAL_OUTPUT_ON_ERROR)), 0, 20);
    }

    /**
     * Depois de uma recarga parcial o navegador pode dizer que tem duas versões da mesma parte, e só uma está na tela.
     * Na dúvida, manda.
     */
    public function shouldBeRefreshed(): bool
    {
        $ditas = array_filter(explode(',', (string) $this->pedido->header(Header::EXCEPT_ONCE_PROPS)), fn (string $c) => str_starts_with($c, $this->nome.'-'));

        return $this->refresh || count(array_unique($ditas)) > 1;
    }
}
