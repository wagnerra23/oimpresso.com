<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\BotMenu;

use App\Contracts\Artigos\ArtigosDaBase;
use App\Contracts\Ia\LimiteDeIa;
use App\Contracts\Motor\AtendenteDoCliente;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Ai\Agents\InboxAssistAgent;
use Modules\Whatsapp\Services\Privacidade\DadosSensiveis;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * O assistente de ajuda (US-WA-335): responde só com artigo aprovado que a empresa liberou ao cliente, diz de onde
 * tirou e, sem artigo que sirva, chama uma pessoa. Fica por cima do assistente do ramo ({@see AtendenteDoCliente}):
 * no canal em que o ramo cuida, é o ramo que responde.
 */
final class AtendenteComArtigos implements AtendenteDoCliente
{
    public const RECURSO = 'robo_de_ajuda';

    /** O canal da última pergunta de {@see ativo()}: o contrato não diz o canal ao pedir a resposta. */
    private bool $eDoRamo = true;

    public function __construct(private readonly AtendenteDoCliente $doRamo, private readonly RecursosDoAtendimento $recursos, private readonly ArtigosDaBase $artigos, private readonly LimiteDeIa $limite) {}

    public function ativo(int $businessId, int $canalId): bool
    {
        $this->eDoRamo = $this->doRamo->ativo($businessId, $canalId);

        return $this->eDoRamo || ($this->recursos->ligado($businessId, self::RECURSO)
            && in_array($canalId, array_map('intval', (array) $this->recursos->ajuste($businessId, 'robo_canais')), true));
    }

    public function apresentacao(int $businessId): string
    {
        return $this->eDoRamo ? $this->doRamo->apresentacao($businessId)
            : 'Olá! Sou o assistente virtual da '.DB::table('business')->where('id', $businessId)->value('name').'. Respondo dúvidas de uso. Para falar com uma pessoa, escreva ATENDENTE. Para eu parar, escreva PARAR.';
    }

    public function responder(int $businessId, ?string $telefone, array $conversa): array
    {
        if ($this->eDoRamo) {
            return $this->doRamo->responder($businessId, $telefone, $conversa);
        }
        $falas = array_column(array_filter($conversa, fn (array $m) => $m['de'] === 'cliente'), 'texto');
        $ultima = (string) end($falas);
        if (preg_match('/^\W*(parar|pare|sair|stop)\W*$/iu', $ultima) === 1) {
            return $this->diz('parar', 'Certo, parei por aqui. Se precisar, escreva VOLTAR ou espere que uma pessoa te responde.', 'pediu_para_parar');
        }
        if (preg_match('/\b(atendente|humano|algu[ée]m|uma pessoa)\b/iu', $ultima) === 1) {
            return $this->diz('pessoa', 'Vou chamar uma pessoa para te atender. Aguarde um instante, por favor.', 'pediu');
        }
        if (preg_match('/^\W*(oi+|ol[áa]|bom dia|boa tarde|boa noite|voltar|tudo bem)\W*$/iu', $ultima) === 1) {
            return $this->diz('conversa', 'Como posso ajudar? Escreva a sua dúvida em uma frase.', null);
        }
        $artigos = $this->artigos->paraOCliente($businessId, implode(' ', array_slice($falas, -3)), 3);
        if ($artigos === []) {
            return $this->naoSei([]);
        }
        $agente = app(InboxAssistAgent::class);
        $texto = $this->limpar(implode("\n", array_map(fn (array $m) => ($m['de'] === 'cliente' ? 'Cliente: ' : 'Assistente: ').str_replace("\n", ' ', $m['texto']), $conversa)));
        $r = trim((string) $this->limite->usar($businessId, 'atendimento.robo', fn () => (string) $agente->prompt($agente->promptRobo($texto, $artigos))));
        // A IA diz em qual artigo se apoiou; sem isso, ou com número que não existe, não vale como resposta.
        $usado = preg_match('/^\s*ARTIGO\s+(\d+)\s*:?\s*(.+)$/su', $r, $m) === 1 ? ($artigos[(int) $m[1] - 1] ?? null) : null;
        $resposta = trim((string) preg_replace('/^[\s:.-]+/u', '', $m[2] ?? ''));
        if ($usado === null || preg_match('/\p{L}{2}/u', $resposta) !== 1) {
            return $this->naoSei($artigos);
        }

        return $this->diz('conversa', $resposta."\n\nFonte: ".$usado['titulo'].$this->endereco($businessId, $usado['id'])."\nSe não resolver, escreva ATENDENTE.", null, ['artigos' => [$usado['id']]]);
    }

    /** @param list<array{id: int, titulo: string}> $artigos @return array{texto: string, desfecho: 'pessoa', motivo: string|null, dados: array<string, mixed>} */
    private function naoSei(array $artigos): array
    {
        return ['texto' => 'Isso eu não sei responder com certeza. Vou chamar uma pessoa para te ajudar.', 'desfecho' => 'pessoa', 'motivo' => 'nao_sei', 'dados' => $artigos === [] ? [] : ['artigos' => array_column($artigos, 'id')]];
    }

    private function endereco(int $businessId, int $artigoId): string
    {
        $codigo = $this->recursos->ligado($businessId, 'artigos_publicos') ? $this->recursos->ajuste($businessId, 'artigos_codigo') : null;

        return $codigo ? "\n".route('atendimento.ajuda.artigo', [$codigo, $artigoId]) : '';
    }

    private function limpar(string $texto): string
    {
        return DadosSensiveis::paraIa($texto);
    }

    /**
     * @param 'conversa'|'pessoa'|'parar' $desfecho
     * @param array<string, mixed> $dados
     * @return array{texto: string, desfecho: 'conversa'|'pessoa'|'parar', motivo: string|null, dados: array<string, mixed>}
     */
    private function diz(string $desfecho, string $texto, ?string $motivo, array $dados = []): array
    {
        return ['texto' => $texto, 'desfecho' => $desfecho, 'motivo' => $motivo, 'dados' => $dados];
    }
}
