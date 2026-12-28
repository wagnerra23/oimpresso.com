<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Contracts\Ia\LimiteDeIa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Plataforma\IaSemResposta;
use App\Support\Privacy\TextoSemPessoas;
use App\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Clinica\Ai\Agents\RascunhoDaEvolucaoAgent;

/**
 * Rascunho da evolução por IA. O texto volta para o campo do profissional e nada é gravado no
 * prontuário: só entra quando ele revisa e registra. Antes de sair, o texto perde tudo o que
 * identifica gente. Passa pelo limite de IA da empresa.
 */
final class RascunhoPorIa
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly TextoSemPessoas $limpeza) {}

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
        $r = app(LimiteDeIa::class)->usar($businessId, 'clinica.ia_evolucao', fn () => IaSemResposta::avisar(fn () => $agente->prompt($pedido)), (int) $autor->id);
        $texto = trim((string) ($r['texto'] ?? ''));
        if ($texto === '') {
            throw new DomainException('Não saiu um rascunho agora. Suas anotações continuam no campo.');
        }

        return $texto;
    }

    /**
     * Tira o que identifica gente: o paciente, o responsável, quem o acompanha e qualquer outra pessoa,
     * com endereço, nascimento, documento, conta e telefone ({@see TextoSemPessoas}).
     */
    public function semIdentificacao(int $businessId, int $contactId, string $texto): string
    {
        $p = DB::table('contacts')->where('business_id', $businessId)->where('id', $contactId)->first(['name', 'mobile', 'landline', 'alternate_number', 'email', 'cpf_cnpj', 'tax_number']) ?? throw new DomainException('Paciente não encontrado.');
        $nomes = [(string) $p->name => '[paciente]'];
        foreach (DB::table('clinica_responsaveis')->where('business_id', $businessId)->where('contact_id', $contactId)->pluck('nome') as $nome) {
            $nomes += [(string) $nome => '[responsável]'];
        }

        return $this->limpeza->limpar($texto, $nomes + $this->limpeza->doCadastro($businessId, $texto), [$p->mobile, $p->landline, $p->alternate_number, $p->cpf_cnpj, $p->tax_number], [$p->email], ditado: true);
    }
}
