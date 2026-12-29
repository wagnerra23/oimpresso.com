<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use App\Contracts\Motor\ConversaDoMotor;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\EmailEAgenda\DadoDeFora;

/**
 * A Jana pergunta ao motor (UC-MOTOR-179). Não decide nem envia: a resposta é a da regra da tela
 * (`ConversaComDono::responder`, que não grava a troca), com os números conferidos da empresa.
 *
 * Mesmo recorte do "Pergunte ao motor" do MCP (`Modules\Jana\Services\Mcp\Negocio\LeitorDoMotor`):
 *  - pedido que cria REGRA ("não cobrar o João") ou mexe na memória não é atendido: volta a frase
 *    pedindo para fazer isso na tela do motor, com o link;
 *  - o degrau (`INTENCOES_DE_AUTONOMIA`, UC-JUNICA-78) é atendido, ao contrário do MCP: "pode cobrar
 *    até 500 sem me perguntar" muda o degrau pela regra do motor, e a resposta diz o que passou a
 *    valer e como desfazer;
 *  - pedido que monta CARTÃO (`INTENCOES_QUE_MONTAM_CARTAO`: "cobra o João", "avisa o João que...") é
 *    atendido, ao contrário do MCP: a proposta espera o dono, e `cartoes` diz qual é;
 *  - os botões da resposta viram links absolutos para telas do motor: `ver_cartao` → o cartão (é lá
 *    que o dono aprova, vendo a mensagem exata), `abrir` → a tela citada (só /forja/motor...),
 *    `perguntar` (que na tela mandaria "cobra o X") → a tela do motor, sem perguntar nada.
 *  - pedido ao gerente (lembrete, rotina, vigia, tarefa: `INTENCOES_DO_GERENTE` do contrato) é
 *    atendido, porque não sai da empresa: avisa só o dono, e a tarefa de cobrança só monta cartões.
 *    O trabalho longo (`INTENCOES_DE_TRABALHO_LONGO`, onda C) também: só lê e, se pedido, monta cartões.
 * O MCP segue com o próprio formato (fontes, superadmin pelo token): por isso o mapeamento é
 * repetido aqui em vez de a Forja depender da Jana. As intenções que criam vêm do contrato, fonte
 * única para os dois.
 *
 * Só o dono: papel `Admin#<empresa>`, ativo e com login (a mesma conferência do celular,
 * {@see DonoDaEmpresa::confere}). Mesmo limite da tela: 30 perguntas por hora por usuário, no
 * contador compartilhado com a tela e o MCP.
 *
 * Tier 0 (ADR 0093/0453): `businessId` e `userId` vêm da conversa autenticada; a leitura roda com a
 * empresa no contexto (`ContextoEmpresa::comEmpresa`), além do filtro explícito de cada consulta.
 */
class ConversaDoMotorParaJana implements ConversaDoMotor
{
    public const CAMINHO_DO_MOTOR = '/forja/motor';

    /**
     * Intenções que não pedem nada e não falam de cartão: números gerais e conversa comum. Todas as
     * outras (inclusive as que nascerem depois) exigem a resposta de agora.
     */
    private const PODEM_REPETIR = ['ajuda', 'sinais', 'por_que', 'resultado'];

    public function disponivelPara(int $businessId, int $userId): bool
    {
        return app(DonoDaEmpresa::class)->confere($businessId, $userId);
    }

    public function precisaDeRespostaDeAgora(string $pergunta): bool
    {
        return ! in_array(app(ConversaComDono::class)->intencao($pergunta), self::PODEM_REPETIR, true);
    }

    public function perguntar(int $businessId, int $userId, string $pergunta): array
    {
        $abrirMotor = ['rotulo' => 'Abrir o motor no oimpresso', 'url' => self::link(self::CAMINHO_DO_MOTOR)];

        if (! $this->disponivelPara($businessId, $userId)) {
            return self::naoAtendida('Só o dono da empresa pode perguntar ao motor de decisão.', []);
        }

        $conversa = app(ConversaComDono::class);
        $pergunta = trim($pergunta);
        if ($pergunta === '') {
            return self::naoAtendida('Escreva a pergunta para o motor.', []);
        }
        if (mb_strlen($pergunta) > ConversaComDono::LIMITE_CARACTERES) {
            return self::naoAtendida('A pergunta para o motor pode ter até '.ConversaComDono::LIMITE_CARACTERES.' caracteres.', []);
        }

        $intencao = $conversa->intencao($pergunta);
        $montaCartao = in_array($intencao, self::INTENCOES_QUE_MONTAM_CARTAO, true);
        $autonomia = in_array($intencao, self::INTENCOES_DE_AUTONOMIA, true);
        if (! $montaCartao && ! $autonomia && in_array($intencao, self::INTENCOES_QUE_CRIAM, true)) {
            return self::naoAtendida(
                'Pelo chat eu não crio a regra de não cobrar e não mexo na memória do gerente. '
                .'Peça isso em "Pergunte ao motor", na tela do motor.',
                [$abrirMotor],
            );
        }

        $chave = ConversaComDono::chaveDoLimite($userId);
        if (RateLimiter::tooManyAttempts($chave, ConversaComDono::LIMITE_POR_HORA)) {
            $minutos = max(1, (int) ceil(RateLimiter::availableIn($chave) / 60));

            return self::naoAtendida('O motor já respondeu '.ConversaComDono::LIMITE_POR_HORA.' perguntas nesta hora. Tente de novo em '.$minutos.' min.', [$abrirMotor]);
        }
        RateLimiter::hit($chave, 3600);

        try {
            $r = app(ContextoEmpresa::class)->comEmpresa(
                $businessId,
                fn (): array => $conversa->responder($businessId, $pergunta, CarbonImmutable::now('America/Sao_Paulo'), $userId, in_array($intencao, [...self::INTENCOES_DO_GERENTE, ...self::INTENCOES_DE_TRABALHO_LONGO], true)),
            );
        } catch (\InvalidArgumentException $e) {
            return self::naoAtendida($e->getMessage(), []);
        }

        $acoes = [];
        foreach ($r['acoes'] as $a) {
            $tipo = (string) ($a['tipo'] ?? '');
            $rotulo = (string) ($a['rotulo'] ?? '');
            $tarefa = (int) ($a['tarefa'] ?? 0);
            $href = $a['href'] ?? null;

            if ($tipo === 'ver_cartao' && $tarefa > 0) {
                $acoes[] = ['rotulo' => $rotulo !== '' ? $rotulo : 'Ver o cartão', 'url' => self::linkDoCartao($tarefa)];
            } elseif ($tipo === 'abrir' && is_string($href) && preg_match('#^/forja/motor(/|$)#', $href) === 1) {
                $acoes[] = ['rotulo' => $rotulo !== '' ? $rotulo : 'Abrir', 'url' => self::link($href)];
            } elseif ($tipo === 'perguntar') {
                // "Montar cobrança de X" cria proposta: por aqui vira link para a tela, nunca pergunta.
                $acoes[] = ['rotulo' => $rotulo !== '' ? $rotulo : 'Abrir o motor', 'url' => $abrirMotor['url']];
            }
        }

        // A resposta vai a um modelo (a Jana): assunto de e-mail e título de compromisso vão marcados como dado (onda C).
        return [
            'resposta' => DadoDeFora::paraIa($r['resposta']),
            'acoes' => $acoes,
            'atendida' => true,
            'cartoes' => $montaCartao ? self::cartoesDasFontes($r['fontes']) : [],
            'registros' => self::registrosCitados($businessId, $r['registros'] ?? [], $r['fontes']),
        ];
    }

    /** No máximo quantos registros a resposta cita; a Jana ainda corta em {@see \Modules\Jana\Services\Ai\RegistrosCitados::MAXIMO}. */
    private const REGISTROS_CITADOS = 12;

    /**
     * Os registros de que a resposta fala, para a Jana oferecer "abrir ao lado" (UC-JUNICA-29): os
     * que a consulta trouxe (cliente e títulos dos maiores vencidos) e, de cada cartão citado, os
     * registros que ele usou (OS, título, venda, cliente, produto), os mesmos do cartão na tela
     * ({@see TelaDoCartao::ligadas}). Só ids da própria empresa; quem abre confere de novo empresa e
     * permissão. Sem tela própria (o caixa previsto) fica de fora.
     *
     * @param  list<array<string, mixed>>  $daResposta
     * @param  list<array{tipo: string, id: int|string}>  $fontes
     * @return list<array{tipo: string, id: int}>
     */
    private static function registrosCitados(int $businessId, array $daResposta, array $fontes): array
    {
        $tarefas = array_slice(self::cartoesDasFontes($fontes), 0, self::REGISTROS_CITADOS);
        $doCartao = [];
        if ($tarefas !== []) {
            $explicacoes = app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => Tarefa::query()
                ->where('business_id', $businessId)
                ->whereIn('id', $tarefas)
                ->get(['id', 'explicacao'])
                ->keyBy('id'));
            foreach ($tarefas as $id) {
                $t = $explicacoes->get($id);
                if ($t !== null) {
                    foreach (TelaDoCartao::ligadas((array) $t->explicacao) as $l) {
                        $doCartao[] = ['tipo' => $l['tipo'], 'id' => (int) $l['id']];
                    }
                }
            }
        }

        $saida = [];
        foreach ([...$daResposta, ...$doCartao] as $r) {
            $tipo = (string) ($r['tipo'] ?? '');
            $id = (int) ($r['id'] ?? 0);
            if ($tipo === '' || $tipo === 'caixa' || $id <= 0) {
                continue;
            }
            $saida["{$tipo}:{$id}"] ??= ['tipo' => $tipo, 'id' => $id];
        }

        return array_slice(array_values($saida), 0, self::REGISTROS_CITADOS);
    }

    /**
     * @param  list<array{tipo: string, id: int|string}>  $fontes
     * @return list<int>
     */
    private static function cartoesDasFontes(array $fontes): array
    {
        $ids = [];
        foreach ($fontes as $f) {
            if ($f['tipo'] === 'tarefa' && (int) $f['id'] > 0) {
                $ids[] = (int) $f['id'];
            }
        }

        return $ids;
    }

    /** Link do cartão: abre a tela do motor com todos os cartões à vista, no cartão citado. */
    public static function linkDoCartao(int $tarefaId): string
    {
        return self::link(self::CAMINHO_DO_MOTOR).'?'.http_build_query(['ver' => 'tudo', 'cartao' => $tarefaId]);
    }

    private static function link(string $caminho): string
    {
        return url($caminho);
    }

    /**
     * @param  list<array{rotulo: string, url: string}>  $acoes
     * @return array{resposta: string, acoes: list<array{rotulo: string, url: string}>, atendida: bool, cartoes: list<int>, registros: list<array{tipo: string, id: int}>}
     */
    private static function naoAtendida(string $resposta, array $acoes): array
    {
        return ['resposta' => $resposta, 'acoes' => $acoes, 'atendida' => false, 'cartoes' => [], 'registros' => []];
    }
}
