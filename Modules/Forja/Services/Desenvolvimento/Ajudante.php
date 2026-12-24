<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\Support\Privacy\PiiRedactor;
use App\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Forja\Ai\Agents\AjudanteDaEquipeAgent;
use Modules\Jana\Entities\Mcp\McpTask;

/**
 * A IA sugere; quem grava e quem publica é a pessoa. O gasto sai do limite de IA da empresa de
 * software e para sozinho quando ele acaba.
 *
 * Do relato saem e-mail, telefone e documento antes de ir para a IA.
 */
final class Ajudante
{
    public function __construct(private readonly LimiteDeIa $limite, private readonly PessoasDaEquipe $pessoas) {}

    /**
     * @param  list<string>  $modulos
     * @return array{titulo: string, modulo: ?string, prioridade: string, porque: string}
     */
    public function triar(string $relato, array $modulos, User $quem): array
    {
        $cru = $this->pedir('triagem', "MODULOS: " . implode(', ', $modulos) . "\nRELATO: " . self::semDadoPessoal($relato), $quem);
        $json = json_decode((string) preg_replace('/^[^{]*|[^}]*$/s', '', $cru), true);
        if (! is_array($json) || trim((string) ($json['titulo'] ?? '')) === '') {
            throw new DomainException('A IA não entendeu este relato. Escreva o título você.');
        }

        return [
            'titulo'     => mb_substr(trim((string) $json['titulo']), 0, 120),
            'modulo'     => in_array($json['modulo'] ?? null, $modulos, true) ? $json['modulo'] : null,
            // Urgente quem diz é a pessoa: a sugestão vai no máximo até alta.
            'prioridade' => ['p0' => 'p1', 'p1' => 'p1'][$json['prioridade'] ?? ''] ?? 'p2',
            'porque'     => mb_substr(trim((string) ($json['porque'] ?? '')), 0, 200),
        ];
    }

    public function rascunho(string $pedido, string $texto, User $quem): string
    {
        return $this->pedir($pedido, self::semDadoPessoal($texto), $quem);
    }

    /**
     * Pedidos parecidos que já existem. É conta de palavras em comum: não gasta IA.
     *
     * @return list<array{id: string, titulo: string, situacao: string, parecido: int}>
     */
    public function parecidos(string $texto, ?string $menos = null, int $quantos = 5): array
    {
        $alvo = self::palavras($texto);
        if (count($alvo) < 2) {
            return [];
        }

        return McpTask::where(function ($q) use ($alvo): void {
            foreach (array_slice($alvo, 0, 12) as $p) {
                $q->orWhere('title', 'like', "%{$p}%");
            }
        })->when($menos, fn ($q) => $q->where('task_id', '!=', $menos))->where('status', '!=', 'cancelled')->orderByDesc('id')->limit(400)->get(['task_id', 'title', 'status'])
            ->map(function (McpTask $t) use ($alvo): array {
                $dela = self::palavras($t->title);

                return ['id' => $t->task_id, 'titulo' => $t->title, 'situacao' => $t->status,
                    'parecido' => (int) round(100 * count(array_intersect($alvo, $dela)) / max(1, min(count($alvo), count($dela))))];
            })->filter(fn (array $t): bool => $t['parecido'] >= 50)->sortByDesc('parecido')->take($quantos)->values()->all();
    }

    private function pedir(string $pedido, string $dados, User $quem): string
    {
        $this->pessoas->exigir($quem, 'fazer');
        if (! Recursos::ligado('ia')) {
            throw new DomainException('As sugestões da IA estão desligadas.');
        }
        $empresa = PessoasDaEquipe::empresa();
        try {
            $texto = $this->limite->usar($empresa, "desenvolvimento.{$pedido}", fn () => trim((string) (new AjudanteDaEquipeAgent($pedido, $empresa))->prompt("DADOS\n{$dados}\nFIM DOS DADOS")), $quem->id);
        } catch (LimiteDeIaAtingido $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            throw new DomainException('A IA não respondeu agora. Tente de novo daqui a pouco.');
        }

        return $texto !== '' ? $texto : throw new DomainException('A IA não devolveu um texto. Tente de novo.');
    }

    private static function semDadoPessoal(string $t): string
    {
        return app(PiiRedactor::class)->redact($t, 'remove');
    }

    /** @return list<string> */
    private static function palavras(string $t): array
    {
        $comuns = ['para', 'como', 'quando', 'onde', 'esta', 'nao', 'com', 'que', 'uma', 'dos', 'das', 'por', 'mais', 'tem', 'ser', 'tela', 'sistema'];

        return array_values(array_unique(array_filter(
            preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($t))) ?: [],
            static fn (string $p): bool => strlen($p) > 2 && ! in_array($p, $comuns, true)
        )));
    }
}
