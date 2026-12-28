<?php

// Um processo de verdade para o teste de cliques ao mesmo tempo (tests/Feature/Concorrencia). Espera a mesma hora
// que os outros e grava pelo serviço real, na empresa fictícia do teste. Uso: php clique-junto.php <caso> <json> <hora>
[, $caso, $json, $hora] = $argv;
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
(require 'bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'array', 'queue.default' => 'null', 'mail.default' => 'array']);
Illuminate\Support\Facades\Http::preventStrayRequests();
$d = json_decode($json, true);
in_array((int) $d['biz'], [98, 99], true) || exit("só empresa fictícia\n");
session(['user.business_id' => $d['biz']]);
$fazer = match ($caso) {
    'mensalidade' => function () use ($d) {
        // SUPERADMIN: processo de teste sem sessão de usuário; o id é da empresa fictícia conferida acima.
        $a = Modules\Associacoes\Entities\Associada::withoutGlobalScopes()->findOrFail($d['id']);
        $s = app(Modules\Associacoes\Services\MensalidadesDaAssociada::class);

        return fn () => $s->gerar($a);
    },
    // Metade faz o acordo, metade marca como pago: a mensalidade só pode seguir um dos dois caminhos.
    'acordo_ou_pago' => function () use ($d) {
        // SUPERADMIN: idem.
        $a = Modules\Associacoes\Entities\Associada::withoutGlobalScopes()->findOrFail($d['id']);

        return $d['i'] % 2 === 0 ? fn () => app(Modules\Associacoes\Services\AcordosDeAtraso::class)->fazer($a, $d['user'], 2, today()->addDays(5)) : fn () => app(Modules\Associacoes\Services\MensalidadesDaAssociada::class)->pagar($a, $d['user']);
    },
    // Quatro cliques em "Marcar como pago": baixa o atrasado uma vez e não toca no mês que vem.
    'pago' => function () use ($d) {
        // SUPERADMIN: idem.
        $a = Modules\Associacoes\Entities\Associada::withoutGlobalScopes()->findOrFail($d['id']);

        return fn () => app(Modules\Associacoes\Services\MensalidadesDaAssociada::class)->pagar($a, $d['user']);
    },
    'fisio' => function () use ($d) {
        $s = app(Modules\Fisio\Services\Agenda\AgendaService::class);

        return fn () => $s->marcar($d['biz'], ['patient_id' => $d['pac'], 'professional_id' => $d['prof'], 'type_id' => $d['tipo'], 'starts_at' => Illuminate\Support\Carbon::parse($d['ini'])]);
    },
    'clinica' => function () use ($d) {
        $s = app(Modules\Clinica\Services\AgendaDaClinica::class);
        $u = App\User::findOrFail($d['prof']);

        return fn () => $s->marcar($u, $d['biz'], ['paciente_nome' => $d['nome'], 'profissional_user_id' => $d['prof'], 'dia' => $d['dia'], 'hora' => '09:00']);
    },
    'custodia' => function () use ($d) {
        // SUPERADMIN: idem.
        $c = Modules\Juridico\Entities\Caso::withoutGlobalScopes()->findOrFail($d['caso']);
        $u = App\User::findOrFail($d['user']);
        $s = app(Modules\Juridico\Services\Escritorio\HonorariosDoCaso::class);

        return fn () => $s->custodia($c, 'repasse', 1000, today(), 'Repasse', $u);
    },
};
$agora = $fazer();
Illuminate\Support\Facades\DB::select('select 1');
while (microtime(true) < (float) $hora) {
    usleep(200);
}
try {
    $agora();
    echo 'ok';
} catch (Throwable $e) {
    echo 'recusado: '.$e::class;
}
