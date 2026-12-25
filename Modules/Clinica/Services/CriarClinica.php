<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Contact;
use App\Services\VivaFibro\NovaEmpresa;
use App\User;
use App\Utils\BusinessUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Clinica\Contracts\RegistroProfissional;
use Modules\Clinica\Entities\Clinica;
use Modules\Clinica\Entities\Membro;
use Modules\NucleoPaciente\Entities\ConviteProfissional;
use Modules\NucleoPaciente\Support\Compartilhamentos;
use RuntimeException;

/**
 * A clínica nasce (PR C4 · ADR 0474 D1 · C4-02/C4-12). Um caminho só, pelo convite do paciente ou
 * pelo "Sou profissional" do site:
 *
 *  1. a empresa nasce por {@see NovaEmpresa} — o MESMO serviço da empresa da associação (ADR 0464);
 *     o pacote é o do plano Grátis (pacote ativo com `clinica_module`, preço zero, sem cobrança);
 *  2. a ficha da clínica, os 5 níveis (papéis do Spatie) e o dono como Responsável técnico;
 *  3. o registro do conselho, conferido pelo serviço do C3 ({@see RegistroProfissional});
 *  4. pelo convite: o paciente vira contato da clínica e nasce o compartilhamento com as
 *     permissões que ele marcou (NucleoPaciente) — o convite vira usado na mesma transação.
 *
 * Tudo numa transação: falhou um passo (convite usado no meio, pacote ausente), nada fica.
 */
final class CriarClinica
{
    public function __construct(
        private readonly NovaEmpresa $novaEmpresa,
        private readonly NiveisDaClinica $niveis,
        private readonly RegistroProfissional $registro,
        private readonly Compartilhamentos $compartilhamentos,
        private readonly BusinessUtil $businessUtil,
    ) {}

    /**
     * @param  array{clinica: string, cidade?: string|null, uf: string, nome: string, email: string, usuario: string, senha: string, profissao: string, numero: string, uf_conselho: string, aceite: mixed}  $d
     * @return array{business_id: int, user_id: int, contact_id: int|null, situacao_conselho: string}
     */
    public function cadastrar(array $d, ?ConviteProfissional $convite = null): array
    {
        if (! filter_var($d['aceite'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw ValidationException::withMessages(['aceite' => 'Aceite os termos de uso e a política de privacidade para criar a clínica.']);
        }
        if (! array_key_exists($d['profissao'], (array) config('clinica.profissoes'))) {
            throw ValidationException::withMessages(['profissao' => 'Escolha a sua profissão.']);
        }
        $pacote = NovaEmpresa::pacoteCom(self::PACOTE, fn ($p) => (float) $p->price === 0.0);
        if ($pacote === null) {
            throw new RuntimeException('Plano Grátis da clínica não configurado: crie no Superadmin um pacote de preço zero com o módulo Clínica.');
        }

        $saida = DB::transaction(function () use ($d, $convite, $pacote) {
            $nova = $this->novaEmpresa->criar(
                ['nome' => trim($d['clinica']), 'documento' => null, 'uf' => strtoupper($d['uf']), 'cidade' => $d['cidade'] ?? null],
                ['nome' => trim($d['nome']), 'email' => mb_strtolower(trim($d['email'])), 'usuario' => trim($d['usuario']), 'senha' => $d['senha']],
                null,
                $pacote,
            );
            $biz = (int) $nova['business']->id;
            /** @var User $user */
            $user = $nova['user'];

            Clinica::withoutGlobalScopes() // SUPERADMIN: cadastro público, sem sessão; grava na empresa que acabou de nascer.
                ->create(['business_id' => $biz, 'nome' => trim($d['clinica']), 'origem' => $convite ? 'convite' : 'site', 'plano' => 'gratis',
                    'responsavel_user_id' => (int) $user->id, 'aceite_versao' => (string) config('clinica.aceite_versao'), 'aceite_em' => now()]);
            Membro::withoutGlobalScopes() // SUPERADMIN: idem.
                ->create(['business_id' => $biz, 'user_id' => (int) $user->id, 'profissao' => $d['profissao']]);
            $this->niveis->garantirPapeis($biz);
            $this->niveis->definir($user, 'responsavel_tecnico', $biz);

            $situacao = $this->registro->cadastrar($biz, $user, $d['profissao'], trim($d['numero']), strtoupper(trim($d['uf_conselho'])));

            $contato = null;
            if ($convite !== null) {
                $contato = $this->paciente($biz, (int) $user->id, (string) ($convite->nome_paciente ?? 'Paciente indicado'));
                try {
                    $this->compartilhamentos->aceitar($convite, $biz, (int) $user->id, $contato);
                } catch (RuntimeException) {
                    throw ValidationException::withMessages(['convite' => 'Peça ao paciente um convite novo: este já foi usado ou venceu.']);
                }
            }

            return ['business' => $nova['business'], 'business_id' => $biz, 'user_id' => (int) $user->id, 'contact_id' => $contato, 'situacao_conselho' => $situacao];
        });

        $this->novaEmpresa->depoisDeCriar($saida['business']);
        unset($saida['business']);

        return $saida;
    }

    public const PACOTE = 'clinica_module';

    /** O paciente indicado vira contato da clínica (pessoa = contact, ADR 0466). Só o nome que ele mesmo mandou. */
    private function paciente(int $biz, int $userId, string $nome): int
    {
        $ref = $this->businessUtil->setAndGetReferenceCount('contacts', $biz);
        $contato = Contact::create([
            'business_id' => $biz,
            'type' => 'customer',
            'contact_type' => 'person',
            'name' => mb_substr(trim($nome), 0, 191),
            'created_by' => $userId,
            'contact_id' => $this->businessUtil->generateReferenceNumber('contacts', $ref, $biz),
            'credit_limit' => 0,
        ]);

        return (int) $contato->id;
    }
}