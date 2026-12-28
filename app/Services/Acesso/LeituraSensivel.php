<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Quem abriu o cadastro de um cliente, de uma pessoa da equipe ou a folha. Só com a regra `auditar_leitura`. */
final class LeituraSensivel
{
    /** @var array<string, string> começo do endereço => o que é */
    private const ONDE = [
        '~^(?:contacts|clientes?)/(\d+)(?:/|$)~' => 'cliente',
        '~^(?:users|usuarios)/(\d+)(?:/|$)~' => 'usuario',
        '~^hrm/payroll/(\d+)(?:/|$)~' => 'folha',
    ];

    public const ROTULOS = ['cliente' => 'Cliente ou fornecedor', 'usuario' => 'Usuário', 'folha' => 'Folha de pagamento'];

    public function __construct(private readonly RegrasDaEmpresa $regras) {}

    public function anotar(Request $request): void
    {
        $u = $request->user();
        if (! $u instanceof User || ! $request->isMethod('GET') || ! $request->hasSession() || $this->regras->vale('auditar_leitura', (int) $u->business_id) === false) {
            return;
        }
        foreach (self::ONDE as $endereco => $oQue) {
            if (preg_match($endereco, $request->decodedPath(), $m) === 1) {
                $linha = ['business_id' => (int) $u->business_id, 'user_id' => (int) $u->id, 'o_que' => $oQue, 'registro_id' => (int) $m[1]];
                // A ficha faz vários pedidos: um registro por pessoa, cadastro e 5 minutos.
                if (! DB::table('acesso_leituras')->where($linha)->where('created_at', '>=', now()->subMinutes(5))->exists()) {
                    DB::table('acesso_leituras')->insert($linha + ['ip' => EnderecoDeRede::de($request), 'created_at' => now()]);
                }

                return;
            }
        }
    }

    /** @return array<int, array{id: int, quando: string, quem: string, o_que: string, nome: string}> as últimas 100 */
    public static function de(int $businessId): array
    {
        $linhas = DB::table('acesso_leituras as l')->join('users as u', 'u.id', '=', 'l.user_id')->where('l.business_id', $businessId)
            ->orderByDesc('l.id')->limit(100)->get(['l.id', 'l.created_at', 'l.o_que', 'l.registro_id', 'u.first_name', 'u.last_name']);
        $nomes = [
            'cliente' => DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $linhas->where('o_que', 'cliente')->pluck('registro_id'))->pluck('name', 'id'),
            'usuario' => DB::table('users')->where('business_id', $businessId)->whereIn('id', $linhas->where('o_que', 'usuario')->pluck('registro_id'))->pluck('username', 'id'),
        ];

        return $linhas->map(fn ($l) => ['id' => (int) $l->id, 'quando' => (string) $l->created_at, 'quem' => trim($l->first_name.' '.$l->last_name),
            'o_que' => self::ROTULOS[$l->o_que] ?? $l->o_que, 'nome' => (string) ($nomes[$l->o_que][$l->registro_id] ?? '#'.$l->registro_id)])->all();
    }
}
