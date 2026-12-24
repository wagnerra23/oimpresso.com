<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Contracts\Ia\LimiteDeIa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Privacy\PiiRedactor;
use App\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Clinica\Ai\Agents\RascunhoDaEvolucaoAgent;

/**
 * Rascunho da evolução por IA. O texto volta para o campo do profissional e nada é gravado no
 * prontuário: só entra quando ele revisa e registra. Antes de sair, o texto perde o nome do paciente,
 * CPF, telefone e e-mail. Passa pelo limite de IA da empresa.
 */
final class RascunhoPorIa
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly PiiRedactor $pii) {}

    public function escrever(int $businessId, User $autor, int $contactId, string $anotacoes): string
    {
        $this->funcoes->exigir($businessId, 'clinica', 'ia_evolucao');
        if (mb_strlen(trim($anotacoes)) < 15) {
            throw new DomainException('Escreva ou dite algumas anotações primeiro.');
        }
        $agente = new RascunhoDaEvolucaoAgent;
        if (! in_array($agente->provider() ?? (string) config('ai.default'), (array) config('clinica.ia.provedores_sem_treino', []), true)) {
            throw new DomainException('A IA configurada não está na lista das que não usam o conteúdo para treino.');
        }
        $pedido = "Anotações do profissional:\n<anotacoes>\n".$this->semIdentificacao($businessId, $contactId, $anotacoes)."\n</anotacoes>\n\nEscreva o rascunho da evolução seguindo as regras.";
        $r = app(LimiteDeIa::class)->usar($businessId, 'clinica.ia_evolucao', fn () => $agente->prompt($pedido), (int) $autor->id);
        $texto = trim((string) ($r['texto'] ?? ''));
        if ($texto === '') {
            throw new DomainException('Não saiu um rascunho agora. Suas anotações continuam no campo.');
        }

        return $texto;
    }

    /** Tira o que identifica o paciente: nome inteiro, cada parte dele, celular e o que tem cara de documento. */
    public function semIdentificacao(int $businessId, int $contactId, string $texto): string
    {
        $p = DB::table('contacts')->where('business_id', $businessId)->where('id', $contactId)->first(['name', 'mobile', 'email', 'cpf_cnpj']) ?? throw new DomainException('Paciente não encontrado.');
        $termos = array_filter([(string) $p->name, (string) $p->mobile, (string) $p->email, (string) $p->cpf_cnpj]);
        foreach (preg_split('/\s+/', (string) $p->name) ?: [] as $parte) {
            // "da", "dos" e afins não identificam ninguém e estragariam o texto.
            if (mb_strlen($parte) >= 3 && ! in_array(mb_strtolower($parte), ['das', 'dos'], true)) {
                $termos[] = $parte;
                $termos[] = Str::ascii($parte);
            }
        }
        usort($termos, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach (array_unique($termos) as $t) {
            $texto = (string) preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($t, '/').'(?![\p{L}\p{N}])/iu', '[paciente]', $texto);
        }

        return $this->pii->redact($texto);
    }
}
