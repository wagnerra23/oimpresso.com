<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Regras de acesso que o administrador da empresa liga. Tudo nasce desligado: empresa sem linha em
 * `acesso_regras` segue como sempre. Horário e rede não valem para administrador, para a empresa
 * nunca se trancar para fora.
 */
final class RegrasDaEmpresa
{
    public const PADRAO = [
        'segundo_fator' => 'livre',        // livre | todos | funcoes
        'segundo_fator_funcoes' => [],     // ids de roles, com 'funcoes'
        'horario' => null,                 // ['dias' => [1..7], 'de' => '07:00', 'ate' => '20:00']
        'redes' => [],                     // IPs ou faixas (CIDR)
        'senha_minimo' => TrocaDeSenha::MINIMO,
        'senha_validade_dias' => 0,        // 0 = não vence
        'senha_sem_repetir' => 0,          // quantas senhas antigas não podem voltar
        'sem_uso_dias' => 0,               // 0 = não bloqueia conta parada
        'suporte_pede_sim' => false,
        'suporte_liberado_ate' => null,    // até quando vale o sim do cliente (LiberacaoDoSuporte)
        'conferir_leituras' => false,      // valores e cadastros só para quem tem a permissão da tela
        'conferir_loja' => false,          // lançamento de outra loja não abre nem grava pelo número
        'conferir_jana' => false,          // a Jana responde com o que quem pergunta vê nas telas
        'relatorios_so_as_proprias' => false, // quem só vê as próprias vendas também só vê as próprias nos relatórios de venda
        'conferir_funcao_de_terceiros' => false, // ninguém dá a outro mais do que pode
        'separar_tarefas' => false,        // função que junta tarefas que convém separar é recusada, não só avisada
        'encerrar_outros_ao_trocar_senha' => false,
        'avisar_lugar_novo' => false,      // e-mail para a pessoa quando entram com a conta dela de um lugar novo
        'copia_dos_dados' => false,
        'pedir_senha_de_novo' => false,    // usuários, funções, segurança, credenciais e contas pedem a senha outra vez
        'auditar_leitura' => false,        // registra quem abriu cadastro de cliente, de usuário e folha
        'contar_uso' => false,             // em que dia cada pessoa usou cada área, para sugerir função mais enxuta
        'proprio_limite' => false,         // desconto e comissão da própria pessoa: só administrador aumenta
        'senha_em_todo_cadastro' => false, // pessoa de contato e associação também recusam senha fácil
        'menu_segue_permissao' => false,   // o menu de RH e mensagens só oferece o que a pessoa abre
        'varias_empresas' => false,        // quem tem login em mais de uma empresa troca entre elas sem sair
        'campos_escondidos' => [],         // grupo de campo => funções que não o veem (CamposSensiveis)
        // Só a plataforma muda (Superadmin › Clientes):
        'encerrar_empresa_desativada' => false,
        'conferir_modulos_do_plano' => false,
        'somente_leitura_vencido' => false,
        'cota_na_equipe' => false,         // a equipe da clínica conta no limite de usuários do plano
        'avisar_plano' => false,           // o administrador vê no menu que o plano acaba ou o limite enche
        'troca_de_plano' => false,         // a empresa confere e pede a troca de plano sozinha
        'avisos_proprios' => false,        // a empresa cadastra os sistemas dela que recebem aviso
    ];

    /** Regras que só a plataforma muda. */
    public const DA_PLATAFORMA = ['encerrar_empresa_desativada', 'conferir_modulos_do_plano', 'somente_leitura_vencido', 'cota_na_equipe', 'avisar_plano', 'troca_de_plano', 'avisos_proprios'];

    /** A regra vale para esta empresa: ligada por ela ou para todas em `config/acesso.php`. */
    public function vale(string $regra, int $businessId): bool
    {
        return (bool) config('acesso.'.$regra) || (bool) $this->de($businessId)[$regra]
            || (array_key_exists($regra, RegrasDaPlataforma::PADRAO) && app(RegrasDaPlataforma::class)->vale($regra));
    }

    /** @return array<string, mixed> */
    public function de(int $businessId): array
    {
        $gravadas = Cache::remember($this->chave($businessId), 60, function () use ($businessId): array {
            try {
                $json = DB::table('acesso_regras')->where('business_id', $businessId)->value('regras');
            } catch (\Illuminate\Database\QueryException) {
                return []; // tabela ainda não migrada: nenhuma regra ligada
            }

            return $json ? (array) json_decode((string) $json, true) : [];
        });

        return array_merge(self::PADRAO, array_intersect_key($gravadas, self::PADRAO));
    }

    /** @param  array<string, mixed>  $regras */
    public function salvar(int $businessId, array $regras): array
    {
        $novas = array_merge($this->de($businessId), array_intersect_key($regras, self::PADRAO));
        DB::table('acesso_regras')->updateOrInsert(
            ['business_id' => $businessId],
            ['regras' => json_encode($novas), 'updated_at' => now(), 'created_at' => now()],
        );
        Cache::forget($this->chave($businessId));

        return $novas;
    }

    /** Mensagem quando a pessoa não pode usar agora, daqui; null quando pode. */
    public function foraDeHoraOuLugar(User $pessoa, ?Request $request, ?CarbonImmutable $agora = null): ?string
    {
        $regras = $this->de((int) $pessoa->business_id);
        if (($regras['horario'] === null && $regras['redes'] === []) || app(ProtecaoDeConta::class)->administra($pessoa, (int) $pessoa->business_id)) {
            return null;
        }

        if ($regras['redes'] !== [] && $request !== null && ! IpUtils::checkIp(EnderecoDeRede::de($request), $regras['redes'])) {
            return 'Seu acesso só é liberado na rede da empresa.';
        }

        $h = $regras['horario'];
        if (is_array($h)) {
            $agora ??= CarbonImmutable::now((string) (DB::table('business')->where('id', $pessoa->business_id)->value('time_zone') ?: config('app.timezone')));
            if (! $this->dentroDoHorario($h, $agora)) {
                return "Seu acesso é liberado das {$h['de']} às {$h['ate']}, nos dias definidos pela empresa.";
            }
        }

        return null;
    }

    /**
     * Só na entrada: conta sem uso há mais dias do que a empresa aceita. Uso é entrar ou estar com uma
     * conexão aberta. Quem não tem histórico não está parado: a contagem começou com o histórico.
     */
    public function contaParada(User $pessoa): ?string
    {
        $dias = (int) $this->de((int) $pessoa->business_id)['sem_uso_dias'];
        if ($dias < 1 || app(ProtecaoDeConta::class)->administra($pessoa, (int) $pessoa->business_id)) {
            return null;
        }
        $uso = max(
            (string) DB::table('acesso_entradas')->where('user_id', $pessoa->id)->whereIn('resultado', ['entrou', 'liberado'])->max('created_at'),
            (string) DB::table('acesso_aparelhos')->where('user_id', $pessoa->id)->max('visto_em'),
        );

        return $uso === '' || $uso >= now()->subDays($dias)->toDateTimeString() ? null
            : "Sua conta ficou mais de {$dias} dias sem uso e foi bloqueada. Peça ao administrador da empresa para liberar.";
    }

    /** Turno que passa da meia-noite (22:00 às 06:00) pertence ao dia em que começou. */
    private function dentroDoHorario(array $h, CarbonImmutable $agora): bool
    {
        $hora = $agora->format('H:i');
        $dias = array_map('intval', (array) $h['dias']);
        if ($h['de'] <= $h['ate']) {
            return in_array($agora->isoWeekday(), $dias, true) && $hora >= $h['de'] && $hora <= $h['ate'];
        }

        return ($hora >= $h['de'] && in_array($agora->isoWeekday(), $dias, true))
            || ($hora <= $h['ate'] && in_array($agora->subDay()->isoWeekday(), $dias, true));
    }

    /**
     * Quem entrou nos últimos 30 dias e ficaria de fora com o horário e as redes informados.
     *
     * @param  array<int, string>  $redes
     * @return array<int, array{pessoa: string, vezes: int}>
     */
    public function quemFicariaDeFora(int $businessId, ?array $horario, array $redes): array
    {
        $fuso = (string) (DB::table('business')->where('id', $businessId)->value('time_zone') ?: config('app.timezone'));
        $admins = app(ProtecaoDeConta::class)->administradoresAtivos($businessId);
        $fora = [];
        $entradas = DB::table('acesso_entradas')->where('business_id', $businessId)->where('resultado', 'entrou')
            ->where('created_at', '>=', now()->subDays(30))->whereNotIn('user_id', $admins)->get(['usuario', 'ip', 'created_at']);
        foreach ($entradas as $e) {
            $quando = CarbonImmutable::parse($e->created_at, (string) config('app.timezone'))->setTimezone($fuso);
            $rede = $redes === [] || IpUtils::checkIp((string) $e->ip, $redes);
            if (! $rede || ($horario && ! $this->dentroDoHorario($horario, $quando))) {
                $fora[$e->usuario] = ($fora[$e->usuario] ?? 0) + 1;
            }
        }
        arsort($fora);

        return array_map(fn ($p, $n) => ['pessoa' => (string) $p, 'vezes' => $n], array_keys($fora), $fora);
    }

    private function chave(int $businessId): string
    {
        return 'acesso.regras.'.$businessId;
    }
}
