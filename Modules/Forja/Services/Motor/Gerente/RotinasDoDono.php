<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Rotina;
use Modules\Forja\Services\Motor\CobrancaPedidaPeloDono;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\Fontes\EstoqueMinimoFonte;

/**
 * Lembretes, rotinas e vigias que o dono cria falando com o gerente (US-FORJA-014, onda B).
 *
 * - Lembrete: uma vez, no dia e hora do fuso America/Sao_Paulo ("me lembra sexta de ligar pro
 *   fornecedor").
 * - Rotina: repete ("todo dia 5 me mostra quem está devendo"), com descrição legível ("todo dia 5
 *   às 8h"). Quando o texto é uma pergunta que a conversa já sabe responder, o aviso leva a
 *   resposta do dia.
 * - Vigia: condição sobre fontes que já existem (estoque de um produto, cliente com conta vencida,
 *   total vencido). O produto ou o cliente é achado pelo nome: um só candidato → o gerente assume;
 *   mais de um → a rotina espera o dono escolher no cartão da tela. Só avisa quando a condição
 *   MUDA para verdadeira; voltar ao normal rearma em silêncio.
 *
 * Quem dispara é a rodada do gerente ({@see RodadaDoGerente}, agendador do módulo). O aviso vira
 * tarefa do gerente na tela ({@see TrabalhosDoGerente::criarAviso}) e vai ao WhatsApp do dono pelo
 * canal de aviso que já existe (a rodada chama; aqui nada é enviado).
 *
 * Quem cria é o dono ({@see \Modules\Forja\Services\Motor\Celular\DonoDaEmpresa}); a checagem fica em
 * {@see PedidoAoGerente} e no controller. Toda consulta filtra `business_id`.
 */
class RotinasDoDono
{
    /** Intenções de consulta da conversa que uma rotina pode repetir ("me mostra quem está devendo"). */
    public const PERGUNTAS_QUE_REPETEM = ['maiores_vencidos', 'sinais', 'prioridades', 'resultado', 'recusadas', 'vai_atrasar', 'conferencia', 'decidir'];

    public const MAX_CANDIDATOS = 5;

    public function __construct(
        private readonly EstoqueMinimoFonte $estoque,
        private readonly CobrancaPedidaPeloDono $cobranca,
        private readonly Vigias $vigias,
        private readonly TrabalhosDoGerente $trabalhos,
    ) {}

    /**
     * Cria a partir da leitura do {@see InterpretadorDePedidos}. A resposta é a frase que o dono lê
     * na conversa.
     *
     * @param  array<string, mixed>  $leitura
     * @return array{status: string, resposta: string, rotina: ?Rotina}
     *   status: criada | confirmar | duplicada | limite | nao_achei | incompleto
     */
    public function criar(int $businessId, int $userId, string $frase, array $leitura, CarbonImmutable $agora): array
    {
        $agora = Agenda::noFusoDoApp($agora);
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório nas rotinas do dono.');
        }
        $tipo = (string) ($leitura['tipo'] ?? '');
        if (! in_array($tipo, Rotina::TIPOS, true)) {
            return self::r('incompleto', 'Não entendi o pedido.');
        }
        if (isset($leitura['erro'])) {
            return self::r('incompleto', self::explicarErro($tipo, (string) $leitura['erro']));
        }
        $max = max(1, (int) config('projectmgmt.motor.gerente_max_rotinas', 50));
        $ativas = Rotina::query()->where('business_id', $businessId)->whereIn('estado', [Rotina::ATIVA, Rotina::CONFIRMAR, Rotina::PAUSADA])->count();
        if ($ativas >= $max) {
            return self::r('limite', 'Você já tem '.$max.' lembretes, rotinas e vigias. Apague algum na lista antes de criar outro.');
        }

        return $tipo === Rotina::VIGIA
            ? $this->criarVigia($businessId, $userId, $frase, $leitura, $agora)
            : $this->criarAgendada($businessId, $userId, $frase, $tipo, $leitura, $agora);
    }

    /**
     * @param  array<string, mixed>  $leitura
     * @return array{status: string, resposta: string, rotina: ?Rotina}
     */
    private function criarAgendada(int $businessId, int $userId, string $frase, string $tipo, array $leitura, CarbonImmutable $agora): array
    {
        $agenda = (array) $leitura['agenda'];
        $texto = mb_substr(trim((string) $leitura['texto']), 0, 300);
        $proximo = Agenda::proximo($agenda, $agora);
        if ($proximo === null) {
            return self::r('incompleto', 'Esse horário já passou. Diga outro dia ou hora.');
        }
        $chaveTexto = ConversaComDono::normalizar($texto);
        foreach (Rotina::query()->where('business_id', $businessId)->where('tipo', $tipo)->whereIn('estado', [Rotina::ATIVA, Rotina::PAUSADA])->get() as $r) {
            if ((array) $r->agenda == $agenda && ConversaComDono::normalizar((string) $r->texto) === $chaveTexto) {
                return ['status' => 'duplicada', 'resposta' => 'Já tenho esse '.($tipo === Rotina::LEMBRETE ? 'lembrete' : 'aviso').': '.$r->descricao.', '.$r->texto.'.', 'rotina' => $r];
            }
        }
        $intencao = app(ConversaComDono::class)->intencao($texto);
        // "me lembra de fechar o caixa" é lembrete, mesmo citando "caixa": só vira pergunta repetida
        // quando o dono não pediu para ser lembrado ("todo dia 5 me mostra quem está devendo").
        $pedeLembrete = preg_match('/\blembr[a-z]*\b/', ConversaComDono::normalizar($frase)) === 1;
        $pergunta = $tipo === Rotina::ROTINA && ! $pedeLembrete && in_array($intencao, self::PERGUNTAS_QUE_REPETEM, true) ? $texto : null;
        $descricao = Agenda::descricao($agenda);

        $rotina = Rotina::query()->create([
            'business_id' => $businessId,
            'user_id'     => $userId,
            'tipo'        => $tipo,
            'estado'      => Rotina::ATIVA,
            'descricao'   => mb_substr($descricao, 0, 200),
            'texto'       => $texto,
            'pedido'      => mb_substr($frase, 0, 1000),
            'pergunta'    => $pergunta,
            'agenda'      => $agenda,
            'proximo_em'  => Agenda::noFusoDoApp($proximo),
        ]);

        $inferido = (array) ($leitura['inferido'] ?? []);
        $nota = match (true) {
            in_array('hora', $inferido, true) && in_array('dia', $inferido, true) => ' Escolhi o dia e a hora porque você não disse.',
            in_array('hora', $inferido, true) => ' Escolhi a hora porque você não disse.',
            in_array('dia', $inferido, true) => ' Escolhi o dia porque você não disse.',
            default => '',
        };
        $resposta = $tipo === Rotina::LEMBRETE
            ? 'Combinado: '.$descricao.' eu te lembro de '.$texto.'.'.$nota
            : 'Combinado: '.$descricao.' eu te '.($pergunta !== null ? 'mostro '.$texto : 'lembro: '.$texto).'.'.$nota;

        return ['status' => 'criada', 'resposta' => $resposta.' Dá para pausar ou apagar na lista de rotinas.', 'rotina' => $rotina];
    }

    /**
     * @param  array<string, mixed>  $leitura
     * @return array{status: string, resposta: string, rotina: ?Rotina}
     */
    private function criarVigia(int $businessId, int $userId, string $frase, array $leitura, CarbonImmutable $agora): array
    {
        $fonte = (string) ($leitura['fonte'] ?? '');
        $condicao = [
            'fonte'      => $fonte,
            'alvo'       => (string) ($leitura['alvo'] ?? ''),
            'limite'     => (float) ($leitura['limite'] ?? 0),
            'comparacao' => (string) ($leitura['comparacao'] ?? '<'),
            'unidade'    => (string) ($leitura['unidade'] ?? ''),
        ];
        $candidatos = [];
        if ($fonte !== 'vencido_total') {
            $palavras = CobrancaPedidaPeloDono::palavrasDoNome((string) ($leitura['alvo_normalizado'] ?? $condicao['alvo']));
            $candidatos = $palavras === [] ? [] : ($fonte === 'estoque'
                ? $this->estoque->produtosComONome($businessId, $palavras)
                : $this->cobranca->contatosComONome($businessId, $palavras));
            if ($candidatos === []) {
                return self::r('nao_achei', $fonte === 'estoque'
                    ? 'Não achei produto com controle de estoque chamado “'.$condicao['alvo'].'”. Confira o nome e peça de novo.'
                    : 'Não achei cliente chamado “'.$condicao['alvo'].'”. Confira o nome e peça de novo.');
            }
        }

        foreach (Rotina::query()->where('business_id', $businessId)->where('tipo', Rotina::VIGIA)->whereIn('estado', [Rotina::ATIVA, Rotina::PAUSADA])->get() as $r) {
            $c = (array) $r->condicao;
            if (count($candidatos) === 1 && ($c['fonte'] ?? '') === $fonte && (int) ($c['alvo_id'] ?? 0) === $candidatos[0]['id'] && (float) ($c['limite'] ?? 0) === $condicao['limite']) {
                return ['status' => 'duplicada', 'resposta' => 'Já estou de olho: '.mb_strtolower(mb_substr($r->descricao, 0, 1)).mb_substr($r->descricao, 1).'.', 'rotina' => $r];
            }
            if ($fonte === 'vencido_total' && ($c['fonte'] ?? '') === $fonte && (float) ($c['limite'] ?? 0) === $condicao['limite']) {
                return ['status' => 'duplicada', 'resposta' => 'Já estou de olho: '.mb_strtolower(mb_substr($r->descricao, 0, 1)).mb_substr($r->descricao, 1).'.', 'rotina' => $r];
            }
        }

        if (count($candidatos) > 1) {
            $lista = array_slice($candidatos, 0, self::MAX_CANDIDATOS);
            $rotina = Rotina::query()->create([
                'business_id' => $businessId,
                'user_id'     => $userId,
                'tipo'        => Rotina::VIGIA,
                'estado'      => Rotina::CONFIRMAR,
                'descricao'   => mb_substr(Vigias::descricao($condicao), 0, 200),
                'texto'       => mb_substr($condicao['alvo'], 0, 300),
                'pedido'      => mb_substr($frase, 0, 1000),
                'condicao'    => $condicao,
                'candidatos'  => $lista,
            ]);
            $nomes = implode('; ', array_map(static fn (array $c): string => $c['nome'], $lista));

            return ['status' => 'confirmar', 'resposta' => 'Achei '.count($candidatos).' '.($fonte === 'estoque' ? 'produtos' : 'clientes').' com esse nome: '.$nomes.'. Escolha qual no cartão do vigia, na lista de rotinas.', 'rotina' => $rotina];
        }

        if ($candidatos !== []) {
            $condicao['alvo_id'] = $candidatos[0]['id'];
            $condicao['alvo_nome'] = $candidatos[0]['nome'];
        }
        $rotina = Rotina::query()->create([
            'business_id' => $businessId,
            'user_id'     => $userId,
            'tipo'        => Rotina::VIGIA,
            'estado'      => Rotina::ATIVA,
            'descricao'   => mb_substr(Vigias::descricao($condicao), 0, 200),
            'texto'       => mb_substr($condicao['alvo_nome'] ?? $condicao['alvo'], 0, 300),
            'pedido'      => mb_substr($frase, 0, 1000),
            'condicao'    => $condicao,
        ]);

        return ['status' => 'criada', 'resposta' => $this->armar($rotina, $agora), 'rotina' => $rotina];
    }

    /**
     * Mede a condição na hora de ligar o vigia: o que já é verdade agora o dono fica sabendo na
     * resposta, e o vigia não repete isso como aviso.
     */
    private function armar(Rotina $rotina, CarbonImmutable $agora): string
    {
        $c = (array) $rotina->condicao;
        $m = $this->vigias->medirTodos((int) $rotina->business_id, [$rotina], $agora)[(int) $rotina->id] ?? null;
        $rotina->vigia_ativo = $m['ativo'] ?? null;
        $rotina->vigia_valor = $m['valor'] ?? null;
        $rotina->save();

        $base = 'Combinado: '.mb_strtolower(mb_substr($rotina->descricao, 0, 1)).mb_substr($rotina->descricao, 1).', eu te aviso.';
        if ($m === null) {
            return $base;
        }
        $agoraEm = ' Agora: '.Vigias::valorEmPalavras($c, $m['valor']).'.';

        return $m['ativo']
            ? $base.$agoraEm.' Já está assim hoje; aviso de novo se voltar ao normal e mudar outra vez.'
            : $base.$agoraEm;
    }

    /**
     * O dono escolhe o produto ou o cliente certo no cartão do vigia ambíguo.
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function confirmar(int $businessId, int $rotinaId, int $escolhaId, CarbonImmutable $agora): array
    {
        $agora = Agenda::noFusoDoApp($agora);
        $r = $this->daEmpresa($businessId, $rotinaId);
        if ($r === null || $r->estado !== Rotina::CONFIRMAR) {
            return ['ok' => false, 'mensagem' => 'Este vigia não espera escolha.'];
        }
        $escolhido = null;
        foreach ((array) $r->candidatos as $c) {
            if ((int) $c['id'] === $escolhaId) {
                $escolhido = $c;
            }
        }
        if ($escolhido === null) {
            return ['ok' => false, 'mensagem' => 'Escolha um dos nomes do cartão.'];
        }
        $condicao = (array) $r->condicao;
        $condicao['alvo_id'] = (int) $escolhido['id'];
        $condicao['alvo_nome'] = (string) $escolhido['nome'];
        $r->condicao = $condicao;
        $r->candidatos = null;
        $r->estado = Rotina::ATIVA;
        $r->descricao = mb_substr(Vigias::descricao($condicao), 0, 200);
        $r->texto = mb_substr((string) $escolhido['nome'], 0, 300);
        $r->save();

        return ['ok' => true, 'mensagem' => $this->armar($r, $agora)];
    }

    /** @return array{ok: bool, mensagem: string} */
    public function pausar(int $businessId, int $rotinaId): array
    {
        $r = $this->daEmpresa($businessId, $rotinaId);
        if ($r === null || $r->estado !== Rotina::ATIVA) {
            return ['ok' => false, 'mensagem' => 'Só dá para pausar o que está ativo.'];
        }
        $r->estado = Rotina::PAUSADA;
        $r->save();

        return ['ok' => true, 'mensagem' => 'Pausado. Nada dispara até você retomar.'];
    }

    /**
     * Retoma: a próxima vez é contada de agora (o que passou na pausa não dispara atrasado).
     *
     * @return array{ok: bool, mensagem: string}
     */
    public function retomar(int $businessId, int $rotinaId, CarbonImmutable $agora): array
    {
        $agora = Agenda::noFusoDoApp($agora);
        $r = $this->daEmpresa($businessId, $rotinaId);
        if ($r === null || $r->estado !== Rotina::PAUSADA) {
            return ['ok' => false, 'mensagem' => 'Só dá para retomar o que está pausado.'];
        }
        if ($r->tipo === Rotina::VIGIA) {
            $r->estado = Rotina::ATIVA;
            $r->save();

            return ['ok' => true, 'mensagem' => $this->armar($r, $agora)];
        }
        $proximo = Agenda::proximo((array) $r->agenda, $agora);
        if ($proximo === null) {
            $r->estado = Rotina::CONCLUIDA;
            $r->save();

            return ['ok' => false, 'mensagem' => 'A hora deste lembrete já passou. Crie outro na conversa.'];
        }
        $r->estado = Rotina::ATIVA;
        $r->proximo_em = Agenda::noFusoDoApp($proximo);
        $r->save();

        return ['ok' => true, 'mensagem' => 'Retomado. Próxima vez: '.$proximo->setTimezone(Agenda::FUSO)->format('d/m \à\s H:i').'.'];
    }

    /** @return array{ok: bool, mensagem: string} */
    public function apagar(int $businessId, int $rotinaId): array
    {
        $r = $this->daEmpresa($businessId, $rotinaId);
        if ($r === null) {
            return ['ok' => false, 'mensagem' => 'Não encontrado.'];
        }
        $r->delete();

        return ['ok' => true, 'mensagem' => 'Apagado.'];
    }

    /**
     * Para a tela: ativas, esperando escolha e pausadas; lembretes já disparados nos últimos 7 dias.
     *
     * @return list<array<string, mixed>>
     */
    public function lista(int $businessId, CarbonImmutable $agora): array
    {
        $agora = Agenda::noFusoDoApp($agora);
        $ordem = [Rotina::CONFIRMAR => 0, Rotina::ATIVA => 1, Rotina::PAUSADA => 2, Rotina::CONCLUIDA => 3];

        return Rotina::query()->where('business_id', $businessId)
            ->where(static function ($q) use ($agora): void {
                $q->whereIn('estado', [Rotina::ATIVA, Rotina::CONFIRMAR, Rotina::PAUSADA])
                    ->orWhere(static fn ($q) => $q->where('estado', Rotina::CONCLUIDA)->where('ultimo_disparo_em', '>=', $agora->subDays(7)));
            })
            ->orderBy('id')->limit(100)->get()
            ->sortBy(static fn (Rotina $r): int => $ordem[$r->estado] ?? 9, SORT_REGULAR)->values()
            ->map(static function (Rotina $r): array {
                $c = (array) ($r->condicao ?? []);

                return [
                    'id'         => (int) $r->id,
                    'tipo'       => (string) $r->tipo,
                    'estado'     => (string) $r->estado,
                    'descricao'  => (string) $r->descricao,
                    'texto'      => (string) $r->texto,
                    'pedido'     => $r->pedido,
                    'proximo_em' => $r->proximo_em !== null ? CarbonImmutable::parse((string) $r->proximo_em)->setTimezone(Agenda::FUSO)->format('d/m H:i') : null,
                    'ultimo_em'  => $r->ultimo_disparo_em !== null ? CarbonImmutable::parse((string) $r->ultimo_disparo_em)->setTimezone(Agenda::FUSO)->format('d/m H:i') : null,
                    'agora'      => $r->tipo === Rotina::VIGIA && $r->vigia_valor !== null ? Vigias::valorEmPalavras($c, (float) $r->vigia_valor) : null,
                    'candidatos' => array_map(static fn (array $x): array => ['id' => (int) $x['id'], 'nome' => (string) $x['nome']], (array) ($r->candidatos ?? [])),
                ];
            })->all();
    }

    /**
     * Lembretes e rotinas cuja hora chegou. Cada disparo vira um aviso (tarefa do gerente) e uma
     * linha da mensagem do celular. Atraso grande (servidor parado) dispara uma vez só e a rotina
     * segue do horário seguinte a agora.
     *
     * @return list<string> linhas para o aviso ao dono
     */
    public function dispararAgendadas(int $businessId, CarbonImmutable $agora): array
    {
        $agora = Agenda::noFusoDoApp($agora);
        $linhas = [];
        $vencidas = Rotina::query()->where('business_id', $businessId)->whereIn('tipo', [Rotina::LEMBRETE, Rotina::ROTINA])
            ->where('estado', Rotina::ATIVA)->whereNotNull('proximo_em')->where('proximo_em', '<=', $agora)->orderBy('proximo_em')->get();
        foreach ($vencidas as $r) {
            $quando = CarbonImmutable::parse((string) $r->proximo_em);
            $chave = 'rotina:'.(int) $r->id.':'.$quando->utc()->format('YmdHi');
            $texto = (string) $r->texto;
            if ($r->tipo === Rotina::LEMBRETE) {
                $titulo = 'Lembrete: '.$texto;
                $disse = 'Lembrete: '.$texto.'.';
                $paraODono = self::maiuscula($texto);
            } elseif ($r->pergunta !== null && $r->pergunta !== '') {
                $resposta = app(ConversaComDono::class)->responder($businessId, (string) $r->pergunta, $agora->setTimezone(Agenda::FUSO)->startOfDay());
                $titulo = self::maiuscula($texto).' ('.$r->descricao.')';
                $disse = mb_substr((string) $resposta['resposta'], 0, 1500);
                $paraODono = 'Ver '.$texto;
            } else {
                $titulo = self::maiuscula($texto).' ('.$r->descricao.')';
                $disse = 'Rotina: '.$texto.'.';
                $paraODono = self::maiuscula($texto);
            }
            $this->trabalhos->criarAviso($businessId, $r->user_id, (int) $r->id, $chave, $titulo, $r->pedido, $disse, mb_substr($paraODono, 0, 300), $agora);
            $linhas[] = $r->tipo === Rotina::LEMBRETE ? 'Lembrete: '.$texto : self::maiuscula($texto).': '.$disse;

            $r->ultimo_disparo_em = $agora;
            if ($r->tipo === Rotina::LEMBRETE) {
                $r->estado = Rotina::CONCLUIDA;
                $r->proximo_em = null;
            } else {
                $proximo = Agenda::proximo((array) $r->agenda, $agora);
                $r->proximo_em = $proximo !== null ? Agenda::noFusoDoApp($proximo) : null;
                if ($proximo === null) {
                    $r->estado = Rotina::CONCLUIDA;
                }
            }
            $r->save();
        }

        return $linhas;
    }

    /**
     * Vigias ativos, dentro da janela do dia (`gerente_vigia_horario`, padrão 7h às 22h): avisa só
     * quando a condição vira verdadeira; quando volta ao normal, rearma sem avisar.
     *
     * @return list<string> linhas para o aviso ao dono
     */
    public function vigiar(int $businessId, CarbonImmutable $agora): array
    {
        $agora = Agenda::noFusoDoApp($agora);
        $janela = (array) config('projectmgmt.motor.gerente_vigia_horario', ['de' => '07:00', 'ate' => '22:00']);
        $hora = $agora->setTimezone(Agenda::FUSO)->format('H:i');
        if ($hora < (string) ($janela['de'] ?? '07:00') || $hora >= (string) ($janela['ate'] ?? '22:00')) {
            return [];
        }
        $vigias = Rotina::query()->where('business_id', $businessId)->where('tipo', Rotina::VIGIA)->where('estado', Rotina::ATIVA)->orderBy('id')->get();
        if ($vigias->isEmpty()) {
            return [];
        }
        $medidas = $this->vigias->medirTodos($businessId, $vigias, $agora->setTimezone(Agenda::FUSO)->startOfDay());

        $linhas = [];
        foreach ($vigias as $v) {
            $m = $medidas[(int) $v->id] ?? null;
            if ($m === null) {
                continue;
            }
            $c = (array) $v->condicao;
            if ($m['ativo'] && $v->vigia_ativo !== true) {
                $valor = Vigias::valorEmPalavras($c, $m['valor']);
                $disse = $v->descricao.': aconteceu. Agora: '.$valor.'.';
                $paraODono = match ((string) ($c['fonte'] ?? '')) {
                    'estoque'         => 'Ver o estoque de '.$v->texto,
                    'cliente_vencido' => 'Ver a conta vencida de '.$v->texto,
                    default           => 'Ver os vencidos a receber',
                };
                $this->trabalhos->criarAviso($businessId, $v->user_id, (int) $v->id, 'vigia:'.(int) $v->id.':'.$agora->utc()->format('YmdHi'), 'Vigia: '.mb_strtolower(mb_substr($v->descricao, 0, 1)).mb_substr($v->descricao, 1), $v->pedido, $disse, $paraODono, $agora);
                $linhas[] = 'Vigia: '.$disse;
                $v->ultimo_disparo_em = $agora;
            }
            $v->vigia_ativo = $m['ativo'];
            $v->vigia_valor = $m['valor'];
            $v->save();
        }

        return $linhas;
    }

    public static function explicarErro(string $tipo, string $erro): string
    {
        return match ($erro) {
            'sem_texto'   => $tipo === Rotina::LEMBRETE ? 'Lembrar de quê? Diga, por exemplo: me lembra sexta de ligar pro fornecedor.' : 'Mostrar o quê? Diga, por exemplo: todo dia 5 me mostra quem está devendo.',
            'ja_passou'   => 'Essa hora já passou. Diga outro dia ou hora.',
            'sem_alvo'    => 'De olho em quê? Diga, por exemplo: avisa se a lona baixar de 10 rolos.',
            'sem_limite'  => 'Abaixo de quanto? Diga, por exemplo: avisa se a lona baixar de 10 rolos.',
            default       => 'Não entendi o vigia. Diga, por exemplo: avisa se a lona baixar de 10 rolos, ou avisa se o João atrasar.',
        };
    }

    /** @return array{status: string, resposta: string, rotina: null} */
    private static function r(string $status, string $resposta): array
    {
        return ['status' => $status, 'resposta' => $resposta, 'rotina' => null];
    }

    private static function maiuscula(string $t): string
    {
        return mb_strtoupper(mb_substr($t, 0, 1)).mb_substr($t, 1);
    }

    private function daEmpresa(int $businessId, int $id): ?Rotina
    {
        return $businessId > 0 ? Rotina::query()->where('business_id', $businessId)->whereKey($id)->first() : null;
    }
}
