<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\RegraCliente;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Memoria\MemoriaDoDono;

/**
 * Regras do dono por cliente (fase 4) e o silêncio pedido na recusa.
 *
 * - `nao_cobrar`: as fontes de cobrança (cobrar, lembrar título grande, lembrar antes do
 *   vencimento) não propõem nada a este cliente, o executor não manda e a regra de envio não
 *   aprova. Criar a regra encerra as propostas de cobrança abertas do cliente.
 * - `tom` (formal | amigavel): o jeito de escrever a mensagem a este cliente.
 * - "Já falei com ele" na recusa: o cliente fica sem AQUELA ação por
 *   `projectmgmt.motor.silencio_ja_falei_dias` (padrão 14).
 *
 * `business_id` vem do chamador e entra em TODA consulta. O cliente precisa ser contato da
 * própria empresa. Tabela ausente (base antiga, lane sqlite das fases anteriores) = sem regra.
 */
class RegrasDoDono
{
    /** Ações que cobram: é delas que "não cobrar" tira o cliente. */
    public const ACOES_DE_COBRANCA = ['cobrar_cliente', 'lembrar_titulo_grande', 'lembrar_antes_vencimento'];

    public const MOTIVO_NAO_COBRAR = 'Regra do dono: não cobrar este cliente.';

    public static function tabela(): bool
    {
        return Schema::hasTable('forja_motor_regras_cliente');
    }

    public static function tomDoCliente(int $businessId, int $clienteId): ?string
    {
        if ($businessId <= 0 || $clienteId <= 0 || ! self::tabela()) {
            return null;
        }
        $valor = RegraCliente::query()
            ->where('business_id', $businessId)
            ->where('contato_id', $clienteId)
            ->where('tipo', RegraCliente::TOM)
            ->value('valor');

        return $valor !== null ? (string) $valor : null;
    }

    public static function naoCobrar(int $businessId, ?int $clienteId): bool
    {
        if ($businessId <= 0 || $clienteId === null || $clienteId <= 0 || ! self::tabela()) {
            return false;
        }

        return RegraCliente::query()
            ->where('business_id', $businessId)
            ->where('contato_id', $clienteId)
            ->where('tipo', RegraCliente::NAO_COBRAR)
            ->exists();
    }

    /**
     * O cliente está fora desta ação por regra do dono (não cobrar) ou por "já falei com ele"
     * (o da recusa daquela ação, ou o da memória do gerente, que vale para tudo que manda algo a ele).
     */
    public function silenciado(int $businessId, string $acaoTipo, ?int $clienteId, CarbonImmutable $hoje): bool
    {
        if ($clienteId === null || $clienteId <= 0) {
            return false;
        }
        $s = $this->silenciados($businessId, $hoje);

        return (in_array($acaoTipo, self::ACOES_DE_COBRANCA, true) && isset($s['nao_cobrar'][$clienteId]))
            || isset($s['ja_falei'][$acaoTipo.'|'.$clienteId])
            || (MemoriaDoDono::falaComPessoa($acaoTipo) && app(MemoriaDoDono::class)->emSilencio($businessId, 'cliente', $clienteId, $hoje) !== null);
    }

    /**
     * Quem está fora do ciclo de hoje.
     *
     * @return array{nao_cobrar: array<int, true>, ja_falei: array<string, true>} ja_falei: "acao|cliente_id"
     */
    public function silenciados(int $businessId, CarbonImmutable $hoje): array
    {
        $saida = ['nao_cobrar' => [], 'ja_falei' => []];
        if ($businessId <= 0) {
            return $saida;
        }
        if (self::tabela()) {
            foreach (RegraCliente::query()->where('business_id', $businessId)->where('tipo', RegraCliente::NAO_COBRAR)->pluck('contato_id') as $id) {
                $saida['nao_cobrar'][(int) $id] = true;
            }
        }

        $dias = app(MemoriaDoDono::class)->diasJaFalei($businessId);
        $recusadas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::RECUSADA)
            ->where('decidida_em', '>=', $hoje->startOfDay()->subDays($dias)->toDateTimeString())
            ->get(['id', 'acao_tipo', 'explicacao']);
        foreach ($recusadas as $t) {
            $e = (array) $t->explicacao;
            if (($e['recusa']['tipo'] ?? null) !== DecisaoDoDono::MOTIVO_JA_FALEI) {
                continue;
            }
            $cliente = (int) ($e['cliente_id'] ?? 0);
            if ($cliente > 0) {
                $saida['ja_falei'][$t->acao_tipo.'|'.$cliente] = true;
            }
        }

        return $saida;
    }

    /**
     * Cria (ou troca) a regra do dono para um cliente da própria empresa.
     *
     * @throws \InvalidArgumentException cliente de outra empresa, tipo ou tom inválido
     */
    public function salvar(int $businessId, int $contatoId, string $tipo, ?string $valor, ?int $userId): RegraCliente
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('Empresa obrigatória.');
        }
        if (! self::tabela()) {
            throw new \DomainException('As regras do dono ainda não estão disponíveis nesta instalação.');
        }
        if (! in_array($tipo, [RegraCliente::NAO_COBRAR, RegraCliente::TOM], true)) {
            throw new \InvalidArgumentException('Tipo de regra inválido.');
        }
        if ($tipo === RegraCliente::TOM && ! in_array($valor, RegraCliente::TONS, true)) {
            throw new \InvalidArgumentException('Escolha o tom: formal ou amigável.');
        }
        if ($this->nomeDoContato($businessId, $contatoId) === null) {
            throw new \InvalidArgumentException('Cliente não encontrado na sua empresa.');
        }

        return DB::transaction(function () use ($businessId, $contatoId, $tipo, $valor, $userId): RegraCliente {
            $regra = RegraCliente::query()->updateOrCreate(
                ['business_id' => $businessId, 'contato_id' => $contatoId, 'tipo' => $tipo],
                ['valor' => $tipo === RegraCliente::TOM ? $valor : null, 'criado_por' => $userId !== null && $userId > 0 ? $userId : null],
            );
            if ($tipo === RegraCliente::NAO_COBRAR) {
                $this->encerrarCobrancasAbertas($businessId, $contatoId);
            }

            return $regra;
        });
    }

    /** Tom padrão = sem regra de tom. */
    public function tirarTom(int $businessId, int $contatoId): void
    {
        if ($businessId <= 0 || ! self::tabela()) {
            return;
        }
        RegraCliente::query()->where('business_id', $businessId)->where('contato_id', $contatoId)->where('tipo', RegraCliente::TOM)->delete();
    }

    /** @throws \Illuminate\Database\Eloquent\ModelNotFoundException regra de outra empresa */
    public function remover(int $businessId, int $regraId): void
    {
        if ($businessId <= 0 || ! self::tabela()) {
            throw new \InvalidArgumentException('Empresa obrigatória.');
        }
        RegraCliente::query()->where('business_id', $businessId)->whereKey($regraId)->firstOrFail()->delete();
    }

    /**
     * As regras da empresa para a tela, com o nome do cliente.
     *
     * @return list<array{id: int, contato_id: int, cliente: string, tipo: string, valor: ?string, criada_em: ?string}>
     */
    public function lista(int $businessId): array
    {
        if ($businessId <= 0 || ! self::tabela()) {
            return [];
        }
        $regras = RegraCliente::query()->where('business_id', $businessId)->orderBy('tipo')->orderByDesc('id')->limit(200)->get();
        if ($regras->isEmpty()) {
            return [];
        }
        $nomes = Schema::hasTable('contacts')
            ? DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $regras->pluck('contato_id')->all())->pluck('name', 'id')->all()
            : [];

        return $regras->map(fn (RegraCliente $r): array => [
            'id'         => (int) $r->id,
            'contato_id' => (int) $r->contato_id,
            'cliente'    => trim((string) ($nomes[$r->contato_id] ?? '')) !== '' ? trim((string) $nomes[$r->contato_id]) : 'Cliente #'.$r->contato_id,
            'tipo'       => (string) $r->tipo,
            'valor'      => $r->valor,
            'criada_em'  => $r->created_at?->toIso8601String(),
        ])->values()->all();
    }

    /**
     * "Não cobrar o João" dito pelo dono na conversa: cria a regra direto. O nome é achado entre
     * os clientes da própria empresa, em PHP (o texto não entra em SQL); ambíguo ou inexistente
     * pergunta qual, sem chutar.
     *
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>}
     */
    public function naoCobrarPeloNome(int $businessId, string $alvo, ?int $userId, CobrancaPedidaPeloDono $busca): array
    {
        $palavras = CobrancaPedidaPeloDono::palavrasDoNome($alvo);
        if ($palavras === []) {
            return ['Diga o nome do cliente que não é para cobrar (ex.: "não cobrar o João Silva").', []];
        }
        if (! self::tabela()) {
            return ['As regras do dono ainda não estão disponíveis nesta instalação. Nada foi mudado.', []];
        }
        $achados = $busca->contatosComONome($businessId, $palavras);
        if ($achados === []) {
            return ['Não achei nenhum cliente seu com esse nome. Escreva o nome como está no cadastro de clientes.', []];
        }
        if (count($achados) > 1) {
            $nomes = array_map(fn (array $c): string => $c['nome'], array_slice($achados, 0, 3));
            $resto = count($achados) - count($nomes);

            return [
                'Achei mais de um cliente com esse nome: '.implode(', ', $nomes).($resto > 0 ? ' e mais '.$resto : '').'. '
                .'Qual deles? Escreva o nome completo (ex.: "não cobrar o '.$nomes[0].'").',
                [],
            ];
        }
        $cliente = $achados[0];
        $regra = $this->salvar($businessId, $cliente['id'], RegraCliente::NAO_COBRAR, null, $userId);

        return [implode("\n", [
            sprintf('Pronto: o motor não vai mais propor nem mandar cobrança para %s.', $cliente['nome']),
            'As propostas de cobrança dele que estavam abertas foram encerradas.',
            'Para voltar a cobrar, tire a regra em "Regras do dono", na tela Decisões do dia.',
        ]), [['tipo' => 'regra', 'id' => (int) $regra->id]]];
    }

    private function nomeDoContato(int $businessId, int $contatoId): ?string
    {
        if ($contatoId <= 0 || ! Schema::hasTable('contacts')) {
            return null;
        }
        $q = DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId);
        if (Schema::hasColumn('contacts', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        $nome = $q->value('name');

        return $nome !== null ? (string) $nome : null;
    }

    private function encerrarCobrancasAbertas(int $businessId, int $contatoId): void
    {
        Tarefa::query()
            ->where('business_id', $businessId)
            ->whereIn('acao_tipo', self::ACOES_DE_COBRANCA)
            ->where('chave', 'cliente:'.$contatoId)
            ->whereIn('status', [Tarefa::PROPOSTA, Tarefa::PARQUEADA])
            ->update(['status' => Tarefa::EXPIRADA, 'decidida_em' => Carbon::now(), 'motivo' => self::MOTIVO_NAO_COBRAR]);
    }
}
