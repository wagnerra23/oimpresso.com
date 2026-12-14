<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use App\Contracts\Motor\LeitorDeSinais;
use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\NomesDosContatos;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\EmailEAgenda\DadoDeFora;

/**
 * Vendas · conversa de WhatsApp de cliente ou fornecedor cadastrado sem resposta da empresa há
 * `whatsapp_horas_sem_resposta` horas (onda D). O mesmo desenho do {@see EmailSemRespostaFonte}:
 *
 * - O fato vem do módulo Whatsapp pelo sinal `whatsapp_sem_resposta` ({@see LeitorDeSinais}): quem,
 *   desde quando e quantas não lidas. Nunca o texto das mensagens; a Forja não lê as tabelas do módulo.
 * - Só contato da PRÓPRIA empresa (conversa ligada a `contacts`); número desconhecido não vira cartão,
 *   e o celular do dono (número interno) fica de fora.
 * - Um cartão por conversa; a hora importa, então o sinal recebe o relógio da aplicação (o mesmo das
 *   datas gravadas nas conversas), não o começo do dia; a hora mostrada no cartão vai no fuso de Brasília. Entra também no ciclo de eventos (de 15 em 15 min), como o e-mail.
 * - O cartão não manda nada: aprovar só registra que alguém vai responder. A resposta sai da caixa de
 *   entrada do WhatsApp, por uma pessoa.
 * - O nome do contato é dado de fora (pode ter vindo do próprio WhatsApp): limpo numa linha.
 *
 * R$ em jogo = 0 (mensagem sem resposta não tem valor medido: a nota vem da urgência).
 * Rendeu (janela 2 dias) = saiu resposta depois da mensagem do cliente, ou a conversa foi resolvida.
 */
final class WhatsappSemRespostaFonte implements FonteDeTarefas
{
    public const ACAO = 'responder_whatsapp';

    public const SINAL = 'whatsapp_sem_resposta';

    private const FUSO = 'America/Sao_Paulo';

    public function __construct(
        private readonly LeitorDeSinais $sinais,
        private readonly NomesDosContatos $contatos,
    ) {}

    public function objetivo(): string
    {
        return 'vendas';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return 2;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $sinal = $this->sinais->porNome(self::SINAL);
        if ($sinal === null) {
            return [];
        }
        $horas = max(1, (int) $ctx->cfg('whatsapp_horas_sem_resposta', 4));
        // a hora importa: o relógio da aplicação (o sinal compara com as datas gravadas nas conversas)
        $agora = CarbonImmutable::now();
        $fatos = $sinal->fatos($ctx->businessId, $agora, ['horas' => $horas]);
        if ($fatos === []) {
            return [];
        }

        $nomes = $this->contatos->deIds($ctx->businessId, array_map(static fn (array $f): int => (int) $f['dados']['contato_id'], $fatos));
        $saida = [];
        foreach ($fatos as $f) {
            $d = $f['dados'];
            $contatoId = (int) $d['contato_id'];
            if (! isset($nomes[$contatoId])) {
                continue; // contato apagado ou de outra empresa: não vira cartão
            }
            $nome = $nomes[$contatoId]['nome'] !== '' ? $nomes[$contatoId]['nome'] : DadoDeFora::limpar((string) ($d['nome_na_conversa'] ?? ''), 60);
            $nome = $nome !== '' ? $nome : 'contato sem nome';
            $fornecedor = $nomes[$contatoId]['tipo'] === 'supplier';
            $h = (int) $d['horas_sem_resposta'];
            $quanto = $h >= 48 ? sprintf('%d dias', intdiv($h, 24)) : sprintf('%d %s', $h, $h === 1 ? 'hora' : 'horas');
            $doCliente = CarbonImmutable::parse((string) $d['ultima_do_cliente']);

            $c = new Candidata(
                objetivo: 'vendas',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.($fornecedor ? 'fornecedor' : 'cliente'),
                chave: 'whatsapp:'.(int) $d['conversa_id'],
                titulo: mb_substr(sprintf('Responder %s no WhatsApp: sem resposta há %s', $nome, $quanto), 0, 250),
                rsEmJogo: 0.0, // mensagem sem resposta não tem valor em jogo: a nota vem da urgência
                urgencia: min(2.0, round(1.0 + 0.25 * intdiv(max(0, $h - $horas), $horas), 2)),
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 3),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.05),
                prazoCurto: true,
                explicacao: [
                    'origem'             => 'whatsapp',
                    'sinal'              => self::SINAL,
                    'referencia'         => (string) $f['referencia'],
                    'conversa_id'        => (int) $d['conversa_id'],
                    'contato_id'         => $contatoId,
                    'contato'            => $nome,
                    'tipo_contato'       => $nomes[$contatoId]['tipo'],
                    // "já falei com ele" na recusa vale para o cliente (regras do dono)
                    'cliente_id'         => $fornecedor ? null : $contatoId,
                    'canal'              => DadoDeFora::limpar((string) ($d['canal'] ?? ''), 60),
                    'ultima_do_cliente'  => $doCliente->toDateTimeString(),
                    'recebida_em'        => $doCliente->setTimezone(self::FUSO)->format('d/m/Y H:i'),
                    'horas_sem_resposta' => $h,
                    'horas_minimo'       => $horas,
                    'nao_lidas'          => (int) ($d['nao_lidas'] ?? 0),
                    'como_responder'     => 'Responda pela caixa de entrada do WhatsApp. O motor não manda mensagem.',
                    'dados_de_fora'      => ['contato'],
                ],
            );
            $c->assunto = 'contato:'.$contatoId;
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $referencia = (string) ($tarefa->explicacao['referencia'] ?? '');
        $doCliente = (string) ($tarefa->explicacao['ultima_do_cliente'] ?? '');
        $sinal = $this->sinais->porNome(self::SINAL);
        if ($referencia === '' || $doCliente === '' || $sinal === null) {
            return null;
        }
        $agora = $sinal->situacao($businessId, $referencia, $hoje);
        if ($agora === null) {
            return null; // conversa apagada: não dá para medir
        }
        $resposta = $agora['ultima_resposta'] ?? null;
        $respondida = is_string($resposta) && $resposta >= $doCliente;
        $resolvida = in_array($agora['status'] ?? null, ['resolved', 'archived'], true);

        return [
            'sucesso'       => $respondida || $resolvida,
            'rs_recuperado' => 0.0,
            'dados'         => ['respondida' => $respondida, 'resolvida' => $resolvida, 'ultima_resposta' => $resposta, 'status' => $agora['status'] ?? null],
        ];
    }
}
