<?php

declare(strict_types=1);

namespace App\Support\Rapidez;

use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;

/**
 * As mesmas rotas do Laravel, com os índices por nome e por ação refeitos uma vez só.
 *
 * O `register()` do RouteServiceProvider do framework manda refazer os dois índices no fim do boot, e cada
 * módulo herda esse `register()`: a lista inteira era percorrida dezenas de vezes por pedido, sempre com o
 * mesmo resultado. Aqui o pedido de refazer só marca o índice como vencido; quem o lê, ou acrescenta uma
 * rota, refaz antes.
 *
 * O cálculo continua sendo o do framework (`parent::`). Com `route:cache` esta classe sai de cena: o Router
 * troca a coleção pela CompiledRouteCollection. É ligada no bootstrap/app.php, antes de qualquer provider.
 */
final class RotasComIndiceUmaVez extends RouteCollection
{
    private bool $nomesVencidos = false;

    private bool $acoesVencidas = false;

    public function refreshNameLookups()
    {
        $this->nomesVencidos = true;
    }

    public function refreshActionLookups()
    {
        $this->acoesVencidas = true;
    }

    /** A rota que entra depois não pode mudar o índice que já deveria estar pronto. */
    public function add(Route $route)
    {
        $this->refazOsNomes();
        $this->refazAsAcoes();

        return parent::add($route);
    }

    public function getByName($name)
    {
        $this->refazOsNomes();

        return parent::getByName($name);
    }

    public function getRoutesByName()
    {
        $this->refazOsNomes();

        return parent::getRoutesByName();
    }

    public function getByAction($action)
    {
        $this->refazAsAcoes();

        return parent::getByAction($action);
    }

    private function refazOsNomes(): void
    {
        if ($this->nomesVencidos) {
            $this->nomesVencidos = false;
            parent::refreshNameLookups();
        }
    }

    private function refazAsAcoes(): void
    {
        if ($this->acoesVencidas) {
            $this->acoesVencidas = false;
            parent::refreshActionLookups();
        }
    }
}
