<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\Trilha;

/** Lê a trilha do período e diz se ela está inteira (US-FIN-101). */
final class TrilhaFinanceira extends Consulta
{
    public function chave(): string
    {
        return 'trilha';
    }

    public function permissoes(): array
    {
        return ['business_settings.access'];
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'de', 'rotulo' => 'De', 'tipo' => 'data', 'obrigatorio' => true, 'padrao' => now()->subDays(7)->toDateString()], ['nome' => 'ate', 'rotulo' => 'Até', 'tipo' => 'data', 'obrigatorio' => true, 'padrao' => now()->toDateString()]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $c = app(Trilha::class)->conferir($biz);
        $l = DB::table('fin_trilha as t')->leftJoin('users as u', 'u.id', '=', 't.user_id')->where('t.business_id', $biz)->whereBetween('t.quando', [self::data($d, 'de')->toDateString(), self::data($d, 'ate')->toDateString().' 23:59:59.999999'])
            ->orderByDesc('t.ordem')->limit(1000)->get(['t.ordem', 't.quando', 'u.first_name', 't.oque', 't.dados']);

        return $this->quadro(['Nº', 'Quando', 'Quem', 'O que', 'Dados'], $l->map(fn ($x) => [(string) $x->ordem, \Carbon\Carbon::parse($x->quando)->format('d/m/Y H:i:s'), (string) ($x->first_name ?? 'Sistema'), (string) $x->oque, (string) $x->dados])->all(),
            [['Registros guardados', (string) $c['registros']], ['Situação', $c['quebra'] === null ? 'Inteira' : "Alterada a partir do nº {$c['quebra']}"]],
            $c['quebra'] === null ? [] : ['Alguém mudou ou apagou registro direto no banco de dados. Compare com a cópia de segurança.']);
    }
}
