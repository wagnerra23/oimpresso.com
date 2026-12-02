<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Business;
use App\Models\VivaFibro\Aceite;
use App\Services\VivaFibro\Documentos;
use App\Support\BR\Cnpj;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Cadastro da associação pelo vivafibro.com.br (PR C1 · ADR 0471 · C1-01/02/08).
 *
 * Um caminho só: a ficha nasce na empresa que vende (WR Sistemas) e a empresa da associação é
 * criada por {@see EmpresaDaAssociacao} — o mesmo serviço que o superadmin usa (ADR 0464). Depois
 * grava os aceites versionados e abre a assinatura em teste grátis pelo {@see CobrancaVivaFibro}
 * (RecurringBilling). Sem os três aceites não existe empresa. Tudo numa transação: falhou um
 * passo, nada fica pela metade.
 */
class CadastroVivaFibro
{
    public function __construct(
        private readonly EmpresaDaAssociacao $empresas,
        private readonly CobrancaVivaFibro $cobranca,
    ) {}

    /**
     * @param  array{associacao: string, cnpj: string, cidade: string, uf: string, nome: string, email: string, usuario: string, senha: string, plano: string, ciclo: string, aceites: array<string, mixed>}  $d
     * @return array{empresa_id: int, usuario_id: int, assinatura_id: int}
     */
    public function cadastrar(array $d, ?string $ip = null, ?string $userAgent = null): array
    {
        $vendedora = (int) config('vivafibro.empresa_vendedora');
        $dona = $vendedora > 0 ? Business::query()->whereKey($vendedora)->value('owner_id') : null;
        if ($dona === null) {
            throw new RuntimeException('Cadastro indisponível no momento: empresa vendedora não configurada.');
        }

        $this->exigirAceites($d['aceites'] ?? []);
        $cnpj = Cnpj::normalizar($d['cnpj']);
        $this->recusarRepetido($cnpj, $d['email'], $d['usuario'], $d['associacao'], $vendedora);

        return DB::transaction(function () use ($d, $cnpj, $vendedora, $dona, $ip, $userAgent) {
            try {
                $ficha = (int) DB::table('assoc_associacoes')->insertGetId([
                    'business_id' => $vendedora,
                    'nome' => trim($d['associacao']),
                    'cidade' => trim($d['cidade']),
                    'uf' => strtoupper($d['uf']),
                    'cnpj' => $cnpj,
                    'situacao' => 'ativa',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['associacao' => 'Já existe uma associação cadastrada com este nome.']);
            }

            $empresa = $this->empresas->criar($vendedora, $ficha, [
                'nome' => trim($d['nome']),
                'email' => mb_strtolower(trim($d['email'])),
                'usuario' => trim($d['usuario']),
                'senha' => $d['senha'],
            ], (int) $dona);
            $usuario = (int) Business::query()->whereKey($empresa)->value('owner_id');

            foreach (Documentos::obrigatorios() as $doc) {
                Aceite::create([
                    'business_id' => $empresa,
                    'user_id' => $usuario,
                    'documento' => $doc,
                    'versao' => (string) Documentos::meta($doc)['versao'],
                    'sha256' => Documentos::sha256($doc),
                    'ip' => $ip,
                    'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                    'aceito_em' => now(),
                ]);
            }

            $assinatura = $this->cobranca->assinar($vendedora, $ficha, $d['plano'], $d['ciclo'], (int) $dona);
            $this->empresas->sincronizarPlano($vendedora, $ficha, $d['plano']);

            return ['empresa_id' => $empresa, 'usuario_id' => $usuario, 'assinatura_id' => $assinatura];
        });
    }

    /** @param  array<string, mixed>  $aceites */
    private function exigirAceites(array $aceites): void
    {
        $faltam = array_filter(Documentos::obrigatorios(), fn (string $doc) => empty($aceites[$doc]));
        if ($faltam !== []) {
            throw ValidationException::withMessages([
                'aceites' => 'Para criar a conta, aceite os termos de uso, a política de privacidade e o contrato de operador de dados.',
            ]);
        }
    }

    private function recusarRepetido(string $cnpj, string $email, string $usuario, string $nome, int $vendedora): void
    {
        $erros = [];
        // Leitura entre empresas SÓ para unicidade: responde sim/não, nenhum dado da outra associação
        // sai daqui (ADR 0464 D4). Cadastro repetido = C1-02.
        $mesmoCnpj = DB::table('assoc_associacoes')->whereNotNull('cnpj')->pluck('cnpj')
            ->contains(fn ($c) => Cnpj::normalizar((string) $c) === $cnpj);
        if ($mesmoCnpj) {
            $erros['cnpj'] = 'Este CNPJ já tem cadastro na VivaFibro. Entre com o usuário da sua associação ou fale com a gente.';
        }
        if (DB::table('users')->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->exists()) {
            $erros['email'] = 'Este e-mail já tem cadastro. Use "Esqueci a senha" na tela de entrada.';
        }
        if (DB::table('users')->where('username', trim($usuario))->exists()) {
            $erros['usuario'] = 'Este usuário já existe. Escolha outro.';
        }
        if (DB::table('assoc_associacoes')->where('business_id', $vendedora)->where('nome', trim($nome))->exists()) {
            $erros['associacao'] = 'Já existe uma associação cadastrada com este nome.';
        }
        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }
    }
}
