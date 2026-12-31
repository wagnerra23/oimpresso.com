<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Jobs\ConvidarContadorJob;

/**
 * Manda ao contador o link para ele criar a própria senha do portal (US-FIN-102). O link vai só para o e-mail dele: se
 * aparecesse aqui, uma empresa poderia entrar como o contador e ver as outras que ele atende.
 */
final class AcessoDoContador extends Rotina
{
    public function chave(): string
    {
        return 'portal_do_contador';
    }

    public function paraFazer(): array
    {
        return ['financeiro.advisor.grant', 'business_settings.access'];
    }

    public function permissoes(): array
    {
        return ['financeiro.advisor.grant', 'business_settings.access'];
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'contador', 'rotulo' => 'Contador', 'tipo' => 'escolha', 'obrigatorio' => true, 'dica' => 'Cadastre antes em Configurações, Contador.',
            'opcoes' => $this->contadores($biz)->orderBy('a.nome')->get()->map(fn ($a) => ['id' => (int) $a->id, 'texto' => "{$a->nome} · {$a->email}"])->all()]];
    }

    private function contadores(int $biz): \Illuminate\Database\Query\Builder
    {
        return DB::table('advisor_business_access as x')->join('advisors as a', 'a.id', '=', 'x.advisor_id')->where('x.business_id', $biz)->whereNull('x.revoked_at')->whereNull('x.deleted_at')->whereNull('a.deleted_at')->where('a.ativo', true)
            ->select('a.id', 'a.nome', 'a.email', 'a.password_hash');
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $a = $this->conta($biz, $d);

        return $this->quadro(['Contador', 'E-mail', 'O que acontece'], [[(string) $a->nome, (string) $a->email, 'Recebe um link, que vale 48 horas, para criar a senha']], [], ['Ao confirmar, um e-mail é enviado ao contador. Ele vê o resultado e baixa os lançamentos, sem gravar nada.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        $a = $this->conta($biz, $d);
        ConvidarContadorJob::dispatch($biz, (int) $a->id)->afterCommit();

        return "Convite enviado para {$a->nome}.";
    }

    private function conta(int $biz, array $d): object
    {
        $a = $this->contadores($biz)->where('a.id', (int) ($d['contador'] ?? 0))->first() ?? throw new \DomainException('Escolha o contador da lista.');

        return $a->password_hash === null ? $a : throw new \DomainException('Este contador já tem senha. Peça que entre pelo portal.');
    }
}
