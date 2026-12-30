<?php

declare(strict_types=1);

namespace App\Services\Shell;

use App\User;
use App\Utils\Util;
use Illuminate\Support\Facades\DB;

/**
 * Sino do layout (UC-SHELL-27 a UC-SHELL-29, UC-SHELL-35 a UC-SHELL-37): as notificações do Laravel da própria pessoa.
 *
 * A tabela `notifications` não tem empresa; o dono é o usuário (`notifiable_id`). Tudo aqui parte do
 * usuário recebido, nunca de um id de pessoa vindo do pedido. Texto e link vêm do mesmo tradutor do sino
 * antigo (`Util::parseNotifications`), para os dois mostrarem o mesmo aviso.
 */
final class Sino
{
    public const POR_PAGINA = 20;

    /** @var array<string, bool> tipo de notificação => o tradutor devolve texto */
    private array $temTexto = [];

    public function __construct(private readonly Util $util) {}

    /**
     * Quantas não lidas a lista mostra. Tipo que nenhum módulo sabe traduzir fica fora da lista, então
     * também fica fora do número: o sino não anuncia o que ninguém consegue abrir.
     */
    public function naoLidas(User $pessoa): int
    {
        $porTipo = DB::table('notifications')
            ->where('notifiable_type', $pessoa->getMorphClass())->where('notifiable_id', $pessoa->getKey())
            ->whereNull('read_at')
            ->selectRaw('type, COUNT(*) as n')->groupBy('type')->pluck('n', 'type');

        $total = 0;
        foreach ($porTipo as $tipo => $n) {
            if ($this->tipoTemTexto($pessoa, (string) $tipo)) {
                $total += (int) $n;
            }
        }

        return $total;
    }

    /**
     * Uma página da lista, da mais nova para a mais antiga.
     *
     * @return array{itens: list<array{id: string, texto: string, url: string, lida: bool, quando: string}>, tem_mais: bool}
     */
    public function itens(User $pessoa, int $pagina = 1): array
    {
        $pagina = max(1, $pagina);
        // Tipo sem tradução sai já na consulta, para não ocupar lugar na página.
        $semTexto = [];
        foreach ($pessoa->notifications()->reorder()->distinct()->pluck('type') as $tipo) {
            if (! $this->tipoTemTexto($pessoa, (string) $tipo)) {
                $semTexto[] = (string) $tipo;
            }
        }
        $linhas = $pessoa->notifications()->reorder()->whereNotIn('type', $semTexto)->orderByDesc('created_at')->orderByDesc('id')
            ->skip(($pagina - 1) * self::POR_PAGINA)->take(self::POR_PAGINA + 1)->get();
        $temMais = $linhas->count() > self::POR_PAGINA;

        $itens = [];
        foreach ($linhas->take(self::POR_PAGINA) as $notificacao) {
            [$texto, $traduzida] = $this->traduzir($notificacao);
            if ($texto === '') {
                continue; // aviso avulso que o tradutor devolveu vazio
            }
            $itens[] = [
                'id' => (string) $notificacao->id,
                'texto' => $texto,
                'url' => (string) ($traduzida['link'] ?? ''),
                'lida' => $notificacao->read_at !== null,
                'quando' => (string) ($traduzida['created_at'] ?? ''),
            ];
        }

        return ['itens' => $itens, 'tem_mais' => $temMais];
    }

    /** Marca como lidas todas as notificações da pessoa; devolve quantas mudaram. */
    public function lerTudo(User $pessoa): int
    {
        return $pessoa->unreadNotifications()->update(['read_at' => now()]);
    }

    /** Marca uma notificação como lida, só se for da pessoa e ainda não lida. */
    public function ler(User $pessoa, string $id): int
    {
        return $pessoa->unreadNotifications()->where('id', $id)->update(['read_at' => now()]);
    }

    private function tipoTemTexto(User $pessoa, string $tipo): bool
    {
        if (! array_key_exists($tipo, $this->temTexto)) {
            $amostra = $pessoa->notifications()->reorder()->where('type', $tipo)->orderByDesc('created_at')->first();
            $this->temTexto[$tipo] = $amostra !== null && $this->traduzir($amostra)[0] !== '';
        }

        return $this->temTexto[$tipo];
    }

    /** @return array{0: string, 1: array<string, mixed>} texto puro e o que o tradutor devolveu */
    private function traduzir(object $notificacao): array
    {
        $traduzida = $this->util->parseNotifications([$notificacao])[0] ?? [];
        $texto = trim(html_entity_decode(strip_tags((string) ($traduzida['msg'] ?? '')), ENT_QUOTES | ENT_HTML5));

        return [$texto, is_array($traduzida) ? $traduzida : []];
    }
}
