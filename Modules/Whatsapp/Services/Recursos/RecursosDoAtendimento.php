<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Recursos;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Whatsapp\Entities\Channel;

/**
 * Chaves das funções novas do atendimento, por empresa, em `business.common_settings`. Tudo nasce
 * desligado: quem não ligar nada segue como antes. Ligar é decisão do dono (US-WA-335).
 *
 * As que mandam mensagem a cliente (`MANDAM_MENSAGEM`) ainda passam pela trava de envio
 * ({@see \App\Services\Envio\TravaDeEnvioAoCliente}): ligar aqui não basta para sair.
 */
final class RecursosDoAtendimento
{
    public const CHAVE = 'atendimento_recursos';

    /** chave => o que muda para quem usa */
    public const RECURSOS = [
        'respostas_automaticas' => 'O menu responde sozinho, nos canais em que você o ativou (no WhatsApp antigo ele já responde)',
        'pesquisa' => 'Pesquisa de satisfação sai sozinha ao resolver a conversa (no WhatsApp antigo ela já sai)',
        'reabrir_conversa' => 'Cliente que volta a escrever reabre a conversa, e a de quem saiu da empresa volta para a fila',
        'so_quem_tem_canal' => 'Conversa só passa para quem tem acesso ao canal dela',
        'fora_do_horario' => 'Fora do expediente, o cliente recebe quando será atendido',
        'encerrar_parada' => 'Conversa sem resposta do cliente é encerrada sozinha, com aviso antes',
        'aviso_do_chamado' => 'O cliente do WhatsApp recebe as perguntas da equipe sobre o chamado dele e é avisado quando termina',
        'prazo_do_chamado' => 'Chamado mostra até quando responder, pela gravidade',
        'agendar' => 'Agendar mensagem para sair na hora marcada',
        'prazos' => 'Prazo de resposta por fila, no horário de trabalho, com aviso antes e quando estoura',
        'distribuicao' => 'Conversa nova vai sozinha para quem está na fila',
        'aprovacao' => 'Resposta de quem está em treinamento passa pelo supervisor',
        'contratos' => 'Contrato de suporte com prazo próprio, horas do mês e apontamento de tempo',
        'esconder_dados' => 'Cartão e senha que o cliente mandou aparecem escondidos',
        'ia' => 'IA classifica a conversa, usa os artigos da base e rascunha artigo (gasta o limite de IA da empresa)',
        'canal_email' => 'O e-mail do cliente vira conversa (cadastre o endereço em Canais)',
        'mostrar_nome' => 'O cliente vê o nome de quem respondeu, no começo da mensagem',
        'rever_artigos' => 'Artigo que ninguém confere há meses volta para o autor rever',
        'robo_de_ajuda' => 'Assistente responde com os artigos liberados ao cliente e chama uma pessoa quando não sabe (gasta o limite de IA)',
        'artigos_publicos' => 'O cliente consulta os artigos liberados por um link',
    ];

    public const MANDAM_MENSAGEM = ['respostas_automaticas', 'pesquisa', 'fora_do_horario', 'encerrar_parada', 'aviso_do_chamado', 'agendar', 'robo_de_ajuda'];

    public const AJUSTES = [
        // dia da semana (0 = domingo) => faixas. Vazio = o expediente cadastrado no RH; sem ele, 24 horas.
        'horario' => [],
        'texto_fora_do_horario' => 'Olá! Agora estamos fora do horário. Voltamos {{volta}} e respondemos por aqui.',
        'horas_para_encerrar' => 48,
        'horas_do_aviso' => 24,
        'texto_do_aviso' => 'Oi! Ainda precisa de ajuda? Sem resposta, vamos encerrar este atendimento. Se precisar, é só escrever.',
        'texto_do_chamado' => 'O chamado {{numero}} foi concluído. {{resposta}}',
        'supervisor_id' => null,
        'em_treinamento' => [],
        'nota_baixa' => 2,
        'minutos_de_aviso' => 15,
        // assunto => campos que a equipe preenche ao encerrar ou abrir chamado
        'formularios' => [],
        // gravidade do chamado (0 a 4) => horas para responder
        'horas_do_chamado' => ['4' => 4, '3' => 24, '2' => 72],
        'assuntos' => [],
        'artigos_codigo' => null,
        'dias_de_silencio' => 60,
        'meses_para_rever' => 6,
        'robo_canais' => [],
    ];

    /** @var array<int, array<string, mixed>> uma leitura por empresa (o provider registra como `scoped`) */
    private array $lido = [];

    public function ligado(int $businessId, string $recurso): bool
    {
        return in_array($recurso, $this->ligados($businessId), true);
    }

    /**
     * Menu e pesquisa já saíam no canal antigo (Baileys) antes de existir chave: lá continuam como estavam,
     * e quem decide é o menu ativo no canal. Nos outros canais, só na empresa que ligou.
     */
    public function respondeSozinho(int $businessId, string $recurso, ?string $tipoDoCanal): bool
    {
        return $tipoDoCanal === Channel::TYPE_WHATSAPP_BAILEYS || $this->ligado($businessId, $recurso);
    }

    /** Quem distribui precisa da conversa de volta na fila; e o e-mail, que é canal novo, nunca foi de outro jeito. */
    public function reabre(int $businessId, bool $porEmail = false): bool
    {
        return $porEmail || $this->ligado($businessId, 'reabrir_conversa') || $this->ligado($businessId, 'distribuicao');
    }

    /** @return list<string> */
    public function ligados(int $businessId): array
    {
        return array_values(array_intersect(array_keys(self::RECURSOS), (array) ($this->ler($businessId)['ligados'] ?? [])));
    }

    /** @param list<string> $recursos */
    public function definir(int $businessId, array $recursos): void
    {
        $estranhos = array_diff($recursos, array_keys(self::RECURSOS));
        if ($estranhos !== []) {
            throw new InvalidArgumentException('Função desconhecida: '.implode(', ', $estranhos));
        }
        $this->gravar($businessId, ['ligados' => array_values(array_unique($recursos))]);
    }

    public function ajuste(int $businessId, string $chave): mixed
    {
        return $this->ajustes($businessId)[$chave];
    }

    /** @return array<string, mixed> */
    public function ajustes(int $businessId): array
    {
        return array_intersect_key((array) ($this->ler($businessId)['ajustes'] ?? []), self::AJUSTES) + self::AJUSTES;
    }

    /** @param array<string, mixed> $valores */
    public function ajustar(int $businessId, array $valores): void
    {
        $this->gravar($businessId, ['ajustes' => array_intersect_key($valores, self::AJUSTES) + (array) ($this->ler($businessId)['ajustes'] ?? [])]);
    }

    /** Empresas que ligaram a função, para as rotinas da agenda. @return list<int> */
    public function empresasCom(string $recurso): array
    {
        return DB::table('business')->where('common_settings', 'like', '%'.self::CHAVE.'%')->orderBy('id')->pluck('id')
            ->map(fn ($id) => (int) $id)->filter(fn (int $id) => $this->ligado($id, $recurso))->values()->all();
    }

    /** @param array<string, mixed> $novo */
    private function gravar(int $businessId, array $novo): void
    {
        DB::transaction(function () use ($businessId, $novo) {
            $tudo = json_decode((string) DB::table('business')->where('id', $businessId)->lockForUpdate()->value('common_settings'), true);
            $tudo = is_array($tudo) ? $tudo : [];
            $tudo[self::CHAVE] = $novo + (array) ($tudo[self::CHAVE] ?? []);
            DB::table('business')->where('id', $businessId)->update(['common_settings' => json_encode($tudo)]);
        });
        unset($this->lido[$businessId]);
    }

    /** @return array<string, mixed> */
    private function ler(int $businessId): array
    {
        if (isset($this->lido[$businessId])) {
            return $this->lido[$businessId];
        }
        try {
            $tudo = json_decode((string) DB::table('business')->where('id', $businessId)->value('common_settings'), true);
        } catch (QueryException $e) {
            // Sem a tabela de empresas (esquema mínimo dos testes) nada está ligado; outro erro sobe.
            throw_if(Schema::hasTable('business'), $e);
            $tudo = null;
        }

        return $this->lido[$businessId] = is_array($tudo) ? (array) ($tudo[self::CHAVE] ?? []) : [];
    }
}
