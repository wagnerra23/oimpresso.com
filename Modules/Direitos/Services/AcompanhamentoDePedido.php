<?php

namespace Modules\Direitos\Services;

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Services\Envio\TravaDeEnvioAoCliente;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Direitos\Entities\Evento;
use Modules\Direitos\Entities\Pedido;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\PacientesDaLinha;

/**
 * Pedidos, prazos e avisos (US-DIREITOS-006/007). Única porta para criar pedido e mudar a situação: cada
 * mudança grava um evento e, se o paciente pediu, manda o aviso pelo WhatsApp.
 *
 * O WhatsApp é do Modules/Whatsapp, pelo contrato do núcleo {@see AvisaClienteWhatsapp} (canal, contato da
 * mesma empresa, opt-out LGPD e celular são conferidos lá). Sem a ligação, ou sem contato do paciente, nada
 * sai e o evento registra o motivo. Os testes usam um dublê: nenhum envio real.
 *
 * Avisos: perícia marcada (data, local e o que levar) e decisão (deferido; ou indeferido com o prazo de
 * recurso e a orientação de procurar advogado ou Defensoria). Nunca promete resultado.
 */
class AcompanhamentoDePedido
{
    public function __construct(private readonly PacientesDaLinha $pacientes) {}

    /** @param array{tipo: string, orgao?: string|null, avisar_whatsapp?: bool, observacao?: string|null} $dados */
    public function criar(Plano $plano, Authenticatable $user, array $dados): Pedido
    {
        return DB::transaction(function () use ($plano, $user, $dados) {
            $tipo = (string) $dados['tipo'];
            $pedido = Pedido::query()->create([
                'business_id' => $plano->business_id,
                'plano_id' => $plano->id,
                'paciente_id' => $plano->paciente_id,
                'tipo' => $tipo,
                'orgao' => trim((string) ($dados['orgao'] ?? '')) !== '' ? trim((string) $dados['orgao']) : (string) config("direitos.tipos_pedido.{$tipo}.orgao", ''),
                'situacao' => 'preparando',
                'avisar_whatsapp' => (bool) ($dados['avisar_whatsapp'] ?? false),
                'observacao' => $dados['observacao'] ?? null,
                'created_by' => (int) $user->getAuthIdentifier(),
            ]);
            $this->evento($pedido, 'situacao', 'preparando', ['tipo' => $tipo], $user);

            return $pedido;
        });
    }

    /** Situações para onde o pedido pode ir agora. @return list<string> */
    public function seguintes(Pedido $pedido): array
    {
        $seg = (array) config("direitos.situacoes.{$pedido->situacao}.seguintes", []);
        if ($pedido->situacao === 'decidido' && $pedido->resultado !== 'indeferido') {
            return [];
        }

        return array_values($seg);
    }

    /**
     * @param  array<string, mixed>  $dados  protocolo, protocolado_em, pericia_em, pericia_local, resultado, decidido_em
     * @return array{enviado: bool, motivo: ?string}|null  o resultado do aviso, ou null se não havia aviso a mandar
     */
    public function mudar(Pedido $pedido, Authenticatable $user, string $nova, array $dados): ?array
    {
        if (! in_array($nova, $this->seguintes($pedido), true)) {
            throw ValidationException::withMessages(['situacao' => 'De "'.Pedido::rotuloDaSituacao($pedido->situacao).'" o pedido não vai para "'.Pedido::rotuloDaSituacao($nova).'".']);
        }

        $detalhe = [];
        switch ($nova) {
            case 'protocolado':
                $protocolo = trim((string) ($dados['protocolo'] ?? ''));
                $em = $this->data($dados['protocolado_em'] ?? null, 'protocolado_em', 'a data do protocolo');
                if ($protocolo === '') {
                    throw ValidationException::withMessages(['protocolo' => 'Informe o número do protocolo: é ele que prova o pedido.']);
                }
                $pedido->protocolo = mb_substr($protocolo, 0, 60);
                $pedido->protocolado_em = $em;
                $detalhe = ['protocolo' => $pedido->protocolo, 'protocolado_em' => $em->toDateString()];
                break;
            case 'pericia_marcada':
                $quando = $this->dataHora($dados['pericia_em'] ?? null);
                $pedido->pericia_em = $quando;
                $pedido->pericia_local = isset($dados['pericia_local']) ? mb_substr(trim((string) $dados['pericia_local']), 0, 160) : null;
                $detalhe = ['pericia_em' => $quando->format('Y-m-d H:i'), 'pericia_local' => $pedido->pericia_local];
                break;
            case 'decidido':
                $resultado = (string) ($dados['resultado'] ?? '');
                if (! in_array($resultado, Pedido::RESULTADOS, true)) {
                    throw ValidationException::withMessages(['resultado' => 'Informe se o pedido foi deferido ou indeferido.']);
                }
                $em = $this->data($dados['decidido_em'] ?? null, 'decidido_em', 'a data da decisão');
                $pedido->resultado = $resultado;
                $pedido->decidido_em = $em;
                $pedido->prazo_recurso_ate = $resultado === 'indeferido' ? $this->prazoRecurso($pedido->orgao, $em) : null;
                $detalhe = ['resultado' => $resultado, 'decidido_em' => $em->toDateString(), 'prazo_recurso_ate' => $pedido->prazo_recurso_ate?->toDateString()];
                break;
            case 'recurso':
                $detalhe = ['protocolo_recurso' => isset($dados['protocolo']) ? mb_substr(trim((string) $dados['protocolo']), 0, 60) : null];
                break;
        }

        return DB::transaction(function () use ($pedido, $user, $nova, $detalhe) {
            if ($nova !== 'decidido' && $pedido->situacao === 'recurso') {
                $pedido->resultado = null;
            }
            if ($nova === 'recurso') {
                $pedido->resultado = null;
                $pedido->prazo_recurso_ate = null;
            }
            $pedido->situacao = $nova;
            $pedido->save();
            $this->evento($pedido, 'situacao', $nova, $detalhe, $user);

            $texto = $this->textoDoAviso($pedido, $nova);

            return $texto === null ? null : $this->avisar($pedido, $texto, $user);
        });
    }

    /** Prazo de recurso a partir da decisão, se o órgão tiver prazo configurado. */
    public function prazoRecurso(?string $orgao, Carbon $decididoEm): ?Carbon
    {
        $dias = (array) config('direitos.prazo_recurso_dias', []);
        $chave = strtoupper(trim((string) $orgao));

        return isset($dias[$chave]) ? $decididoEm->copy()->addDays((int) $dias[$chave]) : null;
    }

    /** Texto do aviso para a situação nova; null quando a situação não gera aviso. */
    public function textoDoAviso(Pedido $pedido, string $situacao): ?string
    {
        $tipo = Pedido::rotuloDoTipo($pedido->tipo);
        $aviso = 'Aviso informativo, não substitui orientação jurídica.';

        if ($situacao === 'pericia_marcada' && $pedido->pericia_em !== null) {
            $local = $pedido->pericia_local ? ' em '.$pedido->pericia_local : '';

            return "A perícia do seu pedido de {$tipo} está marcada para ".$pedido->pericia_em->format('d/m/Y \à\s H:i')."{$local}. "
                .'Leve documento com foto, laudos e exames originais, receitas recentes e o seu roteiro da perícia. Chegue 30 minutos antes. '.$aviso;
        }
        if ($situacao === 'decidido' && $pedido->decidido_em !== null) {
            if ($pedido->resultado === 'deferido') {
                return "O seu pedido de {$tipo} foi deferido em ".$pedido->decidido_em->format('d/m/Y').'. Confira os detalhes na carta de decisão. '.$aviso;
            }
            $prazo = $pedido->prazo_recurso_ate !== null
                ? ' Há prazo para recorrer: pela nossa conta vai até '.$pedido->prazo_recurso_ate->format('d/m/Y').', mas confira a data na carta de decisão.'
                : ' Há prazo para recorrer: confira a data na carta de decisão.';

            return "O seu pedido de {$tipo} foi negado em ".$pedido->decidido_em->format('d/m/Y').".{$prazo} Procure um advogado ou a Defensoria Pública. ".$aviso;
        }

        return null;
    }

    /**
     * Lembrete agendado (US-DIREITOS-008): mesmo canal, mesmo opt-in e mesmo registro do aviso da mudança de
     * situação. O evento guarda a chave do lembrete, para o comando não repetir o mesmo lembrete.
     *
     * @return array{enviado: bool, motivo: ?string}|null  null quando o paciente não pediu aviso
     */
    public function avisarLembrete(Pedido $pedido, string $chave, string $texto): ?array
    {
        return $this->avisar($pedido, $texto, null, ['lembrete' => $chave]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{enviado: bool, motivo: ?string}|null
     */
    private function avisar(Pedido $pedido, string $texto, ?Authenticatable $user, array $extra = []): ?array
    {
        if (! $pedido->avisar_whatsapp) {
            return null;
        }
        if (! app()->bound(AvisaClienteWhatsapp::class)) {
            $r = ['enviado' => false, 'motivo' => 'whatsapp_indisponivel'];
        } elseif (($contato = $this->pacientes->contato((int) $pedido->paciente_id)) === null) {
            $r = ['enviado' => false, 'motivo' => 'sem_contato'];
        } else {
            // Fora da trava do envio automático (exceção do [W] 2026-12-23: saúde, perícia e prazos).
            $r = app(TravaDeEnvioAoCliente::class)->foraDaTrava(fn () => app(AvisaClienteWhatsapp::class)->avisar((int) $pedido->business_id, $contato, $texto));
            $r = ['enviado' => $r['enviado'], 'motivo' => $r['motivo']];
        }
        $this->evento($pedido, 'aviso', $pedido->situacao, $extra + ['texto' => $texto] + $r, $user);

        return $r;
    }

    /** @param array<string, mixed> $detalhe */
    private function evento(Pedido $pedido, string $tipo, ?string $situacao, array $detalhe, ?Authenticatable $user): void
    {
        Evento::query()->create([
            'business_id' => $pedido->business_id,
            'pedido_id' => $pedido->id,
            'tipo' => $tipo,
            'situacao' => $situacao,
            'detalhe' => $detalhe,
            'autor_id' => $user === null ? null : (int) $user->getAuthIdentifier(),
        ]);
    }

    private function data(mixed $v, string $campo, string $rotulo): Carbon
    {
        try {
            $d = Carbon::parse((string) $v)->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages([$campo => "Informe {$rotulo}."]);
        }
        if ($v === null || $v === '' || $d->isAfter(now()->endOfDay())) {
            throw ValidationException::withMessages([$campo => "Informe {$rotulo} (não pode ser no futuro)."]);
        }

        return $d;
    }

    private function dataHora(mixed $v): Carbon
    {
        if ($v === null || $v === '') {
            throw ValidationException::withMessages(['pericia_em' => 'Informe a data e a hora da perícia.']);
        }
        try {
            return Carbon::parse((string) $v);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['pericia_em' => 'Informe a data e a hora da perícia.']);
        }
    }
}
