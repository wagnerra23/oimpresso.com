<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use App\Support\Privacy\PiiRedactor;
use DomainException;
use Illuminate\Support\Carbon;
use Modules\RecurringBilling\Ai\Agents\ConselheiroDaCarteiraAgent;
use Modules\RecurringBilling\Models\Subscription;

/**
 * US-RB-077 — função `ia`: a IA explica e reescreve; quem decide e quem envia é a pessoa. Toda chamada passa pelo limite de
 * IA da empresa. Nome, documento e telefone não saem do sistema, e número que não estava nos dados derruba a resposta.
 */
final class IaDaCarteira
{
    private const CLIENTES = 20;

    public function __construct(
        private readonly FuncoesDaMensalidade $funcoes,
        private readonly NumerosDosContratos $numeros,
        private readonly MensagensDoContrato $mensagens,
        private readonly LimiteDeIa $limite,
        private readonly PiiRedactor $sigilo,
    ) {}

    /** @return list<array{id: int, cliente: string, motivos: list<string>, por_que: string, fazer: string}> só clientes que os sinais já apontaram */
    public function risco(int $businessId, Carbon $hoje, ?int $usuario = null): array
    {
        $this->exigir($businessId);
        $lista = array_slice($this->numeros->risco($businessId, $hoje), 0, self::CLIENTES);
        if ($lista === []) {
            throw new DomainException('Nenhum cliente com sinal de saída agora.');
        }
        $dados = implode("\n", array_map(fn (int $i, array $l) => ($i + 1).'. '.implode('; ', $l['motivos']), array_keys($lista), $lista));
        $r = $this->pedir($businessId, 'risco', $dados, $usuario);
        $saida = [];
        foreach ((array) ($r['clientes'] ?? []) as $c) {
            $l = $lista[(int) ($c['numero'] ?? 0) - 1] ?? null;
            $texto = trim((string) ($c['por_que'] ?? ''));
            if ($l === null || isset($saida[$l['id']]) || $texto === '') {
                continue;
            }
            // Número inventado: fica o sinal como o sistema leu, sem a frase da IA.
            $porQue = $this->inventou($texto, implode('; ', $l['motivos'])) ? implode('; ', $l['motivos']) : $texto;
            $fazer = trim((string) ($c['fazer'] ?? ''));
            $saida[$l['id']] = ['id' => $l['id'], 'cliente' => $l['cliente'], 'motivos' => $l['motivos'], 'por_que' => mb_substr($porQue, 0, 300),
                'fazer' => $this->inventou($fazer, implode('; ', $l['motivos'])) ? '' : mb_substr($fazer, 0, 300)];
        }

        return $saida !== [] ? array_values($saida) : throw new DomainException('A IA não respondeu de um jeito que dê para conferir. Use a lista de sinais.');
    }

    public function reescrever(int $businessId, Subscription $s, string $tipo, ?int $usuario = null, ?Carbon $hoje = null): string
    {
        $this->exigir($businessId);
        $pronta = $this->mensagens->preparar($businessId, $s, $tipo, $hoje);
        $primeiro = preg_match('/^Oi, (.+?)!/u', $pronta, $m) === 1 ? $m[1] : null;
        $dados = $primeiro === null ? $pronta : str_replace($primeiro, '[cliente]', $pronta);
        $texto = trim((string) ($this->pedir($businessId, 'mensagem', $dados, $usuario)['texto'] ?? ''));
        if ($texto === '' || $this->inventou($texto, $pronta) || $this->inventou($pronta, $texto)) {
            throw new DomainException('A IA mudou um valor ou uma data. Use a mensagem pronta.');
        }

        return str_replace('[cliente]', $primeiro ?? 'cliente', $texto);
    }

    /** @return array<string, mixed> */
    private function pedir(int $businessId, string $tarefa, string $dados, ?int $usuario): array
    {
        try {
            $r = $this->limite->usar($businessId, 'mensalidade.'.$tarefa,
                fn () => (new ConselheiroDaCarteiraAgent($tarefa, $businessId))->prompt("DADOS\n".$this->sigilo->redact($dados)."\nFIM DOS DADOS"), $usuario);
        } catch (LimiteDeIaAtingido $e) {
            throw $e; // a mensagem do limite já é a da tela
        } catch (\Throwable $e) {
            report($e);
            throw new DomainException('A IA não respondeu agora. Tente de novo daqui a pouco.');
        }

        return ['clientes' => $r['clientes'] ?? null, 'texto' => $r['texto'] ?? null];
    }

    /** Algum número do texto não está na origem? */
    private function inventou(string $texto, string $origem): bool
    {
        $numeros = fn (string $t) => preg_match_all('/\d+(?:[.,\/]\d+)*/', $t, $m) ? $m[0] : [];

        return array_diff($numeros($texto), $numeros($origem)) !== [];
    }

    private function exigir(int $businessId): void
    {
        if (! $this->funcoes->ligada($businessId, 'ia')) {
            throw new DomainException('Função desligada nesta empresa: ajuda da IA.');
        }
    }
}
