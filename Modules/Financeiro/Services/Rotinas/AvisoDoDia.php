<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Notifications\AvisoDoDiaNotification;
use Modules\Financeiro\Services\ContasDoDia;

/** Aviso da manhã: o que vence hoje e o que atrasou, no sino de uma pessoa da empresa (US-FIN-102). */
final class AvisoDoDia extends Regra
{
    public function chave(): string
    {
        return 'aviso_do_dia';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'pessoa', 'rotulo' => 'Quem recebe o aviso', 'tipo' => 'escolha', 'obrigatorio' => true, 'padrao' => $this->atual($biz)['pessoa'] ?? null,
            'opcoes' => $this->quemPode($biz)->map(fn (User $u) => ['id' => (int) $u->id, 'texto' => trim("{$u->first_name} {$u->last_name}")])->values()->all(),
            'dica' => 'Aparece no sino dela às 7h. Nada vai para cliente.']];
    }

    protected function regra(int $biz, array $d): array
    {
        $pessoa = (int) ($d['pessoa'] ?? 0);

        return $this->quemPode($biz)->contains('id', $pessoa) ? ['pessoa' => $pessoa] : throw new \DomainException('Escolha alguém que veja o painel do financeiro.');
    }

    protected function dizer(array $r): array
    {
        return [['Quem recebe', trim((string) DB::table('users')->where('id', $r['pessoa'])->selectRaw("CONCAT_WS(' ', first_name, last_name) n")->value('n'))]];
    }

    /** Um aviso por dia. Devolve o texto enviado, ou null quando não há o que avisar, já avisou ou a pessoa perdeu o acesso. */
    public static function enviar(int $biz, int $pessoa, string $dia): ?string
    {
        $u = User::query()->where('business_id', $biz)->where('status', 'active')->find($pessoa);
        if ($u === null || ! $u->can('financeiro.dashboard.view') || $u->notifications()->where('type', AvisoDoDiaNotification::class)->where('data->dia', $dia)->exists()) {
            return null;
        }
        $c = app(ContasDoDia::class)->ver($biz, $dia, $u);
        $partes = [];
        foreach ([['receber', 'a receber'], ['pagar', 'a pagar']] as [$tipo, $nome]) {
            foreach ([['hoje', 'quantas_hoje', 'vence hoje', 'vencem hoje'], ['atrasado', 'quantas_atrasadas', 'está em atraso', 'estão em atraso']] as [$valor, $n, $um, $varias]) {
                if ($c[$tipo][$n] > 0) {
                    $partes[] = "{$c[$tipo][$n]} {$nome} ".($c[$tipo][$n] === 1 ? $um : $varias).' ('.self::reais((int) round($c[$tipo][$valor] * 100)).')';
                }
            }
        }
        if ($partes === []) {
            return null;
        }
        $texto = 'Financeiro de hoje: '.implode('; ', $partes).'.';
        $u->notify(new AvisoDoDiaNotification($texto, $dia));

        return $texto;
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function quemPode(int $biz): \Illuminate\Support\Collection
    {
        return User::query()->where('business_id', $biz)->where('user_type', 'user')->where('status', 'active')->orderBy('first_name')->get()->filter(fn (User $u) => $u->can('financeiro.dashboard.view'))->toBase();
    }
}
