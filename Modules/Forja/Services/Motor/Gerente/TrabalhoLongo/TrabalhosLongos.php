<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Gerente\InterpretadorDePedidos;
use Modules\Forja\Services\Motor\Gerente\Passos;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;

/**
 * Criar e cancelar trabalho longo (US-FORJA-017). Só o DONO cria e cancela
 * ({@see DonoDaEmpresa::confere}); `business_id` explícito em toda consulta.
 *
 * - Até `trabalho_longo_max_abertos` trabalhos longos abertos por empresa (o resto espera).
 * - O mesmo pedido já aberto não vira outro: devolve o que existe.
 * - Pedido que só a IA saberia planejar, com a IA desligada: não cria, explica o que sabe fazer.
 * - Cancelar: o passo atual fica parado com "Você cancelou este trabalho.", o trabalhador para no
 *   próximo passo e nada mais é lido nem proposto. Cartões já montados seguem na lista do dono.
 */
class TrabalhosLongos
{
    public function __construct(
        private readonly TrabalhosDoGerente $trabalhos,
        private readonly CaixaDeFerramentas $caixa,
        private readonly IaDoTrabalhador $ia,
        private readonly DonoDaEmpresa $dono,
    ) {}

    /**
     * @param  array<string, mixed>  $leitura  {@see InterpretadorDeTrabalhoLongo::ler()}
     * @return array{status: 'criado'|'ja_existe'|'limite'|'sem_ia'|'nao_dono', trabalho: ?Trabalho, primeiro: string}
     */
    public function criar(int $businessId, int $userId, string $pedido, array $leitura, CarbonImmutable $agora): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no trabalho longo.');
        }
        if (! $this->dono->confere($businessId, $userId)) {
            return ['status' => 'nao_dono', 'trabalho' => null, 'primeiro' => ''];
        }
        $livre = (bool) ($leitura['livre'] ?? false);
        if ($livre && ! $this->ia->disponivel()) {
            return ['status' => 'sem_ia', 'trabalho' => null, 'primeiro' => ''];
        }

        $assinatura = sha1($livre
            ? 'livre|'.InterpretadorDePedidos::normalizar($pedido)
            : (string) $leitura['assunto'].'|'.json_encode($leitura['plano'] ?? []).'|'.json_encode($leitura['acoes_pedidas'] ?? []));
        $abertos = Trabalho::query()->where('business_id', $businessId)->where('tipo', TrabalhoLongoReceita::TIPO)
            ->whereIn('estado', [Trabalho::TRABALHANDO, Trabalho::PRECISA_DE_VOCE])->orderByDesc('id')->get();
        $igual = $abertos->first(static fn (Trabalho $t): bool => (((array) ($t->dados ?? []))['assinatura'] ?? null) === $assinatura);
        if ($igual !== null) {
            return ['status' => 'ja_existe', 'trabalho' => $igual, 'primeiro' => ''];
        }
        if ($abertos->count() >= max(1, (int) config('projectmgmt.motor.trabalho_longo_max_abertos', 3))) {
            return ['status' => 'limite', 'trabalho' => null, 'primeiro' => ''];
        }

        $primeiro = $this->primeiroPasso($leitura);
        $t = Trabalho::query()->create([
            'business_id'  => $businessId,
            'user_id'      => $userId,
            'chave'        => 'conversa:'.(string) Str::uuid(),
            'origem'       => Trabalho::ORIGEM_CONVERSA,
            'origem_id'    => null,
            'tipo'         => TrabalhoLongoReceita::TIPO,
            'titulo'       => self::titulo($pedido, $leitura),
            'pedido'       => mb_substr($pedido, 0, 1000),
            'estado'       => Trabalho::TRABALHANDO,
            'proxima_acao' => '',
            'passos'       => [Passos::novo('planejar', $livre ? 'Planejar com a IA quais dados da empresa ler' : 'Planejar o levantamento', Passos::GERENTE)],
            'dados'        => [
                'leitura'    => [
                    'assunto'       => (string) ($leitura['assunto'] ?? 'livre'),
                    'plano'         => array_values((array) ($leitura['plano'] ?? [])),
                    'acoes_pedidas' => array_values((array) ($leitura['acoes_pedidas'] ?? [])),
                    'livre'         => $livre,
                ],
                'assinatura' => $assinatura,
            ],
        ]);

        return ['status' => 'criado', 'trabalho' => $this->trabalhos->avancar($t, $agora), 'primeiro' => $primeiro];
    }

    /**
     * @return array{ok: bool, mensagem: string}
     */
    public function cancelar(int $businessId, int $trabalhoId, int $userId, CarbonImmutable $agora): array
    {
        if ($businessId <= 0 || ! $this->dono->confere($businessId, $userId)) {
            return ['ok' => false, 'mensagem' => 'Só o dono da empresa cancela trabalhos do gerente.'];
        }
        $t = Trabalho::query()->where('business_id', $businessId)->where('tipo', TrabalhoLongoReceita::TIPO)->whereKey($trabalhoId)->first();
        if ($t === null || $t->estado === Trabalho::FEITO || self::cancelado($t)) {
            return ['ok' => false, 'mensagem' => 'Trabalho não encontrado, já concluído ou já cancelado.'];
        }
        $passos = (array) $t->passos;
        $i = Passos::atual($passos);
        if ($i === null) {
            return ['ok' => false, 'mensagem' => 'Este trabalho já terminou.'];
        }
        $passos = Passos::parado($passos, $i, 'Você cancelou este trabalho.');
        $dados = (array) ($t->dados ?? []);
        $dados['cancelado_por'] = $userId;
        $dados['cancelado_em'] = $agora->toIso8601String();
        unset($dados['parado_pelo_dono'], $dados['na_fila_em']);
        $t->dados = $dados;
        $this->trabalhos->salvar($t, $passos, $agora);

        return ['ok' => true, 'mensagem' => 'Trabalho cancelado. Cartões que eu já tinha montado continuam na sua lista para você decidir.'];
    }

    public static function cancelado(Trabalho $t): bool
    {
        return isset(((array) ($t->dados ?? []))['cancelado_por']);
    }

    /**
     * O resultado para o cartão da tarefa (null quando não é trabalho longo ou ainda não há nada).
     *
     * @return array<string, mixed>|null
     */
    public static function paraTela(Trabalho $t): ?array
    {
        if ($t->tipo !== TrabalhoLongoReceita::TIPO) {
            return null;
        }
        $dados = (array) ($t->dados ?? []);
        $r = $dados['relatorio'] ?? null;

        return [
            'relatorio'    => is_array($r) ? $r : null,
            'cancelado'    => self::cancelado($t),
            'pode_cancelar' => ! self::cancelado($t) && $t->estado !== Trabalho::FEITO,
            'ao_vivo'      => self::aoVivo($t),
        ];
    }

    /** Quantas linhas da última leitura o detalhe mostra "ao vivo". */
    public const LINHAS_AO_VIVO = 3;

    /**
     * O que a Jana está lendo agora, para o detalhe da tarefa (tela única, UC-JUNICA-48): a última
     * leitura gravada pelo trabalhador, com o passo e as primeiras linhas (primeira coluna e o
     * resto). `lendo` só enquanto ela trabalha. Sem leitura, feita ou cancelada: null.
     *
     * @return array{onde: string, linhas: list<array{0: string, 1: string}>, lendo: bool}|null
     */
    public static function aoVivo(Trabalho $t): ?array
    {
        $coletas = (array) (((array) ($t->dados ?? []))['coletas'] ?? []);
        $ultima = $coletas === [] ? null : (array) end($coletas);
        if ($ultima === null || $t->estado === Trabalho::FEITO || self::cancelado($t)) {
            return null;
        }
        $linhas = array_map(static function ($l): array {
            $l = array_values(array_map(static fn ($c): string => trim((string) $c), (array) $l));

            return [$l[0] ?? '', implode(' · ', array_filter(array_slice($l, 1), static fn (string $c): bool => $c !== ''))];
        }, array_slice((array) ($ultima['linhas'] ?? []), 0, self::LINHAS_AO_VIVO));

        return [
            'onde'   => mb_substr((string) ($ultima['passo'] ?? ''), 0, 200),
            'linhas' => $linhas,
            'lendo'  => $t->estado === Trabalho::TRABALHANDO,
        ];
    }

    /** O que o gerente vai fazer primeiro, para a resposta de uma linha. */
    private function primeiroPasso(array $leitura): string
    {
        $plano = (array) ($leitura['plano'] ?? []);
        if ($plano === []) {
            return 'planejar com a IA quais dados da empresa ler';
        }
        $p = (array) $plano[0];
        $nome = (string) ($p['ferramenta'] ?? '');
        if (! $this->caixa->tem($nome)) {
            return 'planejar o levantamento';
        }

        return Str::lcfirst($this->caixa->ferramenta($nome)->passo($this->caixa->argumentos($nome, (array) ($p['argumentos'] ?? []))));
    }

    /** @param  array<string, mixed>  $leitura */
    public static function titulo(string $pedido, array $leitura): string
    {
        $plano = (array) ($leitura['plano'] ?? []);
        $args = (array) (((array) ($plano[0] ?? []))['argumentos'] ?? []);
        $acoes = array_flip((array) ($leitura['acoes_pedidas'] ?? []));

        $titulo = match ((string) ($leitura['assunto'] ?? 'livre')) {
            'clientes_parados'       => 'Clientes sem comprar há mais de '.(int) ($args['dias'] ?? 90).' dias'.(isset($acoes['reativar']) ? ' e a reativação' : ''),
            'compras_por_fornecedor' => 'Compras '.((string) ($args['produto'] ?? '') !== '' ? 'de '.$args['produto'].' ' : '').'por fornecedor, últimos '.(int) ($args['meses'] ?? 6).' meses',
            'cobrar_semana'          => isset($acoes['cobrar']) ? 'O que cobrar esta semana, com o motivo' : 'Quem está devendo e o que vence',
            'os_atrasadas'           => 'OS atrasadas e por quê'.(isset($acoes['avisar_os']) ? ', com aviso aos clientes' : ''),
            default                  => Str::limit(trim($pedido), 120, '…'),
        };

        return mb_substr($titulo, 0, 200);
    }
}
