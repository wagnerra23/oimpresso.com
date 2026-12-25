<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\AnoDeVendas;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Muitas pessoas ao mesmo tempo, em ambiente de teste: cada uma com a própria sessão, todas pedindo juntas.
 * Recusa produção e endereço que não seja da própria máquina. As pessoas criadas são apagadas no fim.
 */
class MedirDesempenho extends Command
{
    protected $signature = 'desempenho:medir {url : endereço local, ex.: http://127.0.0.1:8123}
        {--empresa=98 : empresa de teste} {--pessoas=100} 
        {--em=10 : segundos em que todas clicam uma vez; 0 é no mesmo instante} {--limite=3000 : tempo máximo de 95% dos pedidos, em ms}
        {--vendas=0 : cria um ano com tantas vendas, mede os relatórios do ano e apaga}
        {--telas= : endereços separados por vírgula; sem nada, o início e as listas}';

    private const TELAS = '/home,/sells-list-json?per_page=25,/contacts?type=customer&draw=1&start=0&length=25,/users?draw=1&start=0&length=25';

    private const RELATORIOS = ['profit-loss', 'purchase-sell', 'tax-report', 'product-sell-report', 'stock-report', 'customer-supplier', 'expense-report', 'sell-payment-report', 'trending-products', 'sales-representative-report'];

    protected $description = 'Mede as telas com muitas pessoas ao mesmo tempo, só em ambiente de teste';

    public function handle(): int
    {
        $url = rtrim((string) $this->argument('url'), '/');
        if ($this->getLaravel()->environment('production', 'staging') || ! in_array(parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost'], true)) {
            $this->error('Só em ambiente de teste e no endereço da própria máquina.');

            return self::FAILURE;
        }
        $empresa = (int) $this->option('empresa');
        $n = max(1, min(200, (int) $this->option('pessoas')));
        $telas = array_values(array_filter(array_map('trim', explode(',', (string) ($this->option('telas') ?: self::TELAS)))));
        $vendas = max(0, min(100_000, (int) $this->option('vendas')));
        if ($vendas > 0) {
            $ano = now()->year - 1;
            $telas = array_map(fn (string $r): string => "/reports/{$r}?draw=1&start=0&length=25&start_date={$ano}-01-01&end_date={$ano}-12-31", self::RELATORIOS);
        }
        $pessoas = $this->criar($empresa, $n);
        $dado = new AnoDeVendas($empresa, (int) $pessoas[0]->id);
        try {
            if ($vendas > 0) {
                $dado->criar($vendas, now()->year - 1);
            }
            $cookies = array_map(fn (User $u): string => $this->sessao($u), $pessoas);
            $tudo = [];
            foreach ($telas as $tela) {
                [$tempos, $erros] = $this->juntas($url.$tela, $cookies, max(0, (int) $this->option('em')));
                sort($tempos);
                $tudo[] = ['tela' => Str::before($tela, '?'), 'pessoas' => $n, 'erros' => $erros, 'metade_ms' => $tempos[intdiv($n, 2)], 'p95_ms' => $tempos[(int) ceil($n * .95) - 1], 'pior_ms' => $tempos[$n - 1]];
            }
        } finally {
            $dado->apagar();
            $ids = array_map(fn (User $u): int => (int) $u->id, $pessoas);
            foreach (['acesso_aparelhos', 'acesso_contas', 'acesso_uso'] as $t) {
                DB::table($t)->where('business_id', $empresa)->whereIn('user_id', $ids)->delete();
            }
            DB::table('model_has_roles')->where('model_type', User::class)->whereIn('model_id', $ids)->delete();
            DB::table('users')->where('business_id', $empresa)->whereIn('id', $ids)->delete();
        }
        $this->table(['Tela', 'Pessoas', 'Erros', 'Metade (ms)', '95% (ms)', 'Pior (ms)'], $tudo);
        $ruins = array_filter($tudo, fn (array $l): bool => $l['erros'] > 0 || $l['p95_ms'] > (int) $this->option('limite'));

        return $ruins === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @return list<User> */
    private function criar(int $empresa, int $n): array
    {
        $papel = Role::query()->where('name', 'Admin#'.$empresa)->firstOrFail();
        $saida = [];
        for ($i = 0; $i < $n; $i++) {
            $u = User::create(['business_id' => $empresa, 'user_type' => 'user', 'first_name' => 'Medida', 'username' => 'medida_'.Str::lower(Str::random(12)),
                'password' => Str::random(40), 'status' => 'active', 'allow_login' => 1, 'language' => 'pt']);
            $u->assignRole($papel);
            $saida[] = $u;
        }

        return $saida;
    }

    /** Uma sessão pronta, como a de quem acabou de entrar. */
    private function sessao(User $u): string
    {
        $sessao = app('session')->driver();
        $sessao->flush();
        $sessao->setId(Str::random(40));
        $sessao->put(Auth::guard('web')->getName(), $u->id);
        $sessao->put('_token', Str::random(40));
        $sessao->save();
        $nome = (string) config('session.cookie');

        return $nome.'='.rawurlencode(Crypt::encrypt(CookieValuePrefix::create($nome, Crypt::getKey()).$sessao->getId(), false));
    }

    /**
     * @param  list<string>  $cookies
     * @param  int  $em  segundos em que os pedidos se espalham
     * @return array{0: list<int>, 1: int}
     */
    private function juntas(string $url, array $cookies, int $em): array
    {
        $multi = curl_multi_init();
        $todos = [];
        foreach ($cookies as $c) {
            $h = curl_init($url);
            curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_COOKIE => $c, CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-Requested-With: XMLHttpRequest'], CURLOPT_PROXY => '']);
            $todos[] = $h;
        }
        $inicio = microtime(true);
        $entrou = 0;
        do {
            $devem = $em === 0 ? count($todos) : min(count($todos), 1 + (int) floor((microtime(true) - $inicio) * count($todos) / $em));
            for (; $entrou < $devem; $entrou++) {
                curl_multi_add_handle($multi, $todos[$entrou]);
            }
            curl_multi_exec($multi, $correndo);
            curl_multi_select($multi, .02);
        } while ($correndo > 0 || $entrou < count($todos));
        $tempos = [];
        $erros = 0;
        foreach ($todos as $h) {
            $tempos[] = (int) round(1000 * (float) curl_getinfo($h, CURLINFO_TOTAL_TIME));
            $erros += curl_getinfo($h, CURLINFO_HTTP_CODE) === 200 ? 0 : 1;
            curl_multi_remove_handle($multi, $h);
        }
        curl_multi_close($multi);

        return [$tempos, $erros];
    }
}
