<?php

declare(strict_types=1);

namespace App\Services\Espaco;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Superadmin\Entities\Subscription;
use Throwable;

/**
 * Espaço da empresa (ADR 0475 · PR U1): qual recorte do sistema a empresa do contexto enxerga.
 *
 * A regra mora em `config/espacos.php`. Uma empresa está num espaço quando a assinatura dela traz
 * o pacote do espaço (flag marcada no Superadmin) ou quando o detector do módulo dono diz que sim
 * (ex.: empresa de associação filiada, ADR 0464). Nenhum id de empresa no código.
 *
 * Fonte única para o menu ({@see \App\Services\ShellMenuBuilder}), para a rota
 * ({@see \App\Http\Middleware\RespeitaEspacoDaEmpresa}) e para o shell do React (`shell.espaco`),
 * para que menu, endereço e tela nunca discordem.
 */
class EspacoDaEmpresa
{
    /** @var array<int, string|null> */
    private array $cache = [];

    /** Empresa do contexto: a da sessão (troca de empresa) ou a do próprio usuário. */
    public function empresaDe(?Authenticatable $user): int
    {
        $sessao = session('user.business_id');

        return (int) ($sessao ?: ($user?->getAttribute('business_id') ?? 0));
    }

    /** Chave do espaço da empresa (ex.: `associacao`) ou null quando ela vê o sistema inteiro. */
    public function chave(int $businessId): ?string
    {
        if ($businessId <= 0) {
            return null;
        }
        if (array_key_exists($businessId, $this->cache)) {
            return $this->cache[$businessId];
        }
        // Uma resposta por pedido: menu, rota e shell perguntam a mesma coisa várias vezes.
        $atributos = app()->bound('request') ? request()->attributes : null;
        $chaveCache = 'espaco_da_empresa.'.$businessId;
        if ($atributos !== null && $atributos->has($chaveCache)) {
            return $this->cache[$businessId] = $atributos->get($chaveCache);
        }

        $achado = null;
        foreach ((array) config('espacos', []) as $chave => $espaco) {
            if (is_array($espaco) && $this->pertence($businessId, $espaco)) {
                $achado = (string) $chave;
                break;
            }
        }

        $atributos?->set($chaveCache, $achado);

        return $this->cache[$businessId] = $achado;
    }

    /** @return array<string, mixed>|null */
    public function doUsuario(?Authenticatable $user): ?array
    {
        $chave = $this->chave($this->empresaDe($user));

        return $chave === null ? null : ['chave' => $chave] + (array) config("espacos.{$chave}");
    }

    /** O primeiro trecho do endereço fica fora do espaço? Devolve o grupo (vendas, fiscal...) ou null. */
    public function foraDoEspaco(string $chave, string $primeiroTrecho): ?string
    {
        $trecho = strtolower(trim($primeiroTrecho, '/'));
        if ($trecho === '') {
            return null;
        }
        foreach ((array) config("espacos.{$chave}.fora", []) as $grupo => $trechos) {
            if (in_array($trecho, (array) $trechos, true)) {
                return (string) $grupo;
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $espaco */
    private function pertence(int $businessId, array $espaco): bool
    {
        $pacote = (string) ($espaco['pacote'] ?? '');
        if ($pacote !== '' && $this->assinaturaTem($businessId, $pacote)) {
            return true;
        }

        $detector = $espaco['detector'] ?? null;
        if (is_array($detector) && count($detector) === 2 && class_exists((string) $detector[0])) {
            try {
                return (bool) app((string) $detector[0])->{(string) $detector[1]}($businessId);
            } catch (Throwable) {
                // Módulo dono sem tabelas nesta instalação: a empresa não está no espaço.
                return false;
            }
        }

        return false;
    }

    /**
     * A assinatura ATIVA da empresa traz a flag do espaço no pacote? Lê o `package_details` gravado
     * na assinatura (a cópia do pacote do Superadmin no momento da assinatura), a mesma fonte que o
     * ModuleUtil consulta — mas só a flag do espaço, sem "módulo instalado": espaço não é módulo.
     */
    private function assinaturaTem(int $businessId, string $flag): bool
    {
        if (! class_exists(Subscription::class)) {
            return false;
        }
        try {
            /** @var Subscription|null $assinatura */
            $assinatura = Subscription::active_subscription($businessId);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        $detalhes = $assinatura?->package_details;
        if (is_string($detalhes)) {
            $detalhes = json_decode($detalhes, true);
        }

        return is_array($detalhes) && ! empty($detalhes[$flag]);
    }
}
