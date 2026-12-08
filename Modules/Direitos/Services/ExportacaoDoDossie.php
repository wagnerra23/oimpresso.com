<?php

namespace Modules\Direitos\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Direitos\Entities\Documento;
use Modules\Direitos\Entities\Evento;
use Modules\Direitos\Entities\Pedido;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\ConsentimentoDoApp;

/**
 * Exportar o dossiê de direitos com o consentimento do paciente (US-DIREITOS-009). O dossiê é da pessoa:
 * só sai do sistema quando ela autorizou no app, e cada saída fica registrada.
 *
 *  - CONSENTIMENTO: é o do NucleoPaciente, no Model dele ({@see ConsentimentoDoApp}, finalidade
 *    `direitos_exportar_dossie`, versão de `direitos.exportacao.versao`). Nenhuma tabela própria. A pessoa
 *    liga e desliga na tela de autorizações do app ({@see Portal\AutorizacaoDoDossie}); retirar vale na hora.
 *  - REGISTRO: cada exportação grava `download` na auditoria do núcleo ({@see Auditoria}), que é onde a
 *    pessoa vê quem levou os dados dela.
 *  - CONTEÚDO: só o que é do Direitos (pedidos, linha do tempo e documentos gerados) e o aviso educativo.
 *    O laudo e o resto do Dossiê do paciente são dos donos deles e não entram aqui.
 *
 * Sem sessão (app do paciente), toda consulta escolhe a empresa do paciente (ADR 0093).
 */
class ExportacaoDoDossie
{
    public const FINALIDADE = 'direitos_exportar_dossie';

    public function versao(): string
    {
        return (string) config('direitos.exportacao.versao', 'v1');
    }

    public function autorizado(int $businessId, int $pacienteId): bool
    {
        return $this->ativos($businessId, $pacienteId)->where('version', $this->versao())->exists();
    }

    public function autorizar(int $businessId, int $pacienteId, string $canal, ?string $ip = null): void
    {
        if ($this->autorizado($businessId, $pacienteId)) {
            return;
        }
        // SUPERADMIN: grava na empresa do próprio paciente (app do paciente, sem sessão).
        ConsentimentoDoApp::withoutGlobalScopes()->create([
            'business_id' => $businessId, 'patient_id' => $pacienteId, 'purpose' => self::FINALIDADE, 'version' => $this->versao(),
            'granted_at' => now(), 'revoked_at' => null, 'ip' => $ip, 'channel' => $canal,
        ]);
    }

    public function revogar(int $businessId, int $pacienteId): int
    {
        return $this->ativos($businessId, $pacienteId)->update(['revoked_at' => now()]);
    }

    /**
     * O que sai no PDF: só o que é do Direitos.
     *
     * @return array{pedidos: list<array<string, mixed>>, documentos: list<array{titulo: string, em: ?string}>}
     */
    public function conteudo(Plano $plano): array
    {
        $biz = (int) $plano->business_id;
        $pedidos = Pedido::query()->where('business_id', $biz)->where('plano_id', $plano->id)->orderBy('id')->get();
        $eventos = Evento::query()->where('business_id', $biz)->whereIn('pedido_id', $pedidos->pluck('id')->all())->orderBy('id')->get()->groupBy('pedido_id');

        return [
            'pedidos' => $pedidos->map(fn (Pedido $p) => [
                'tipo' => Pedido::rotuloDoTipo($p->tipo),
                'orgao' => $p->orgao,
                'situacao' => Pedido::rotuloDaSituacao($p->situacao),
                'resultado' => $p->resultado,
                'protocolo' => $p->protocolo,
                'protocolado_em' => $p->protocolado_em?->format('d/m/Y'),
                'pericia_em' => $p->pericia_em?->format('d/m/Y H:i'),
                'pericia_local' => $p->pericia_local,
                'decidido_em' => $p->decidido_em?->format('d/m/Y'),
                'prazo_recurso_ate' => $p->prazo_recurso_ate?->format('d/m/Y'),
                'linha' => ($eventos->get($p->id) ?? collect())->where('tipo', 'situacao')
                    ->map(fn (Evento $e) => ['situacao' => Pedido::rotuloDaSituacao((string) $e->situacao), 'em' => $e->created_at?->format('d/m/Y')])
                    ->values()->all(),
            ])->values()->all(),
            'documentos' => Documento::query()->where('business_id', $biz)->where('plano_id', $plano->id)->orderBy('id')->get()
                ->map(fn (Documento $d) => ['titulo' => ModelosDeDocumento::modelo($d->modelo)['titulo'] ?? $d->modelo, 'em' => $d->created_at?->format('d/m/Y')])
                ->values()->all(),
        ];
    }

    /** Registra a saída na auditoria do núcleo do paciente. */
    public function registrar(Plano $plano, Authenticatable $user): void
    {
        Auditoria::query()->create([
            'business_id' => (int) $plano->business_id,
            'evento' => 'download',
            'ator' => 'usuario',
            'user_id' => (int) $user->getAuthIdentifier(),
            'paciente_id' => (int) $plano->paciente_id,
            'referencia_tipo' => 'direitos_dossie',
            'referencia_id' => (int) $plano->id,
            'detalhes' => ['finalidade' => self::FINALIDADE, 'versao' => $this->versao()],
        ]);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<ConsentimentoDoApp> */
    private function ativos(int $businessId, int $pacienteId): \Illuminate\Database\Eloquent\Builder
    {
        // SUPERADMIN: lê na empresa do próprio paciente (app sem sessão); a tela da equipe passa a empresa da sessão.
        return ConsentimentoDoApp::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('patient_id', $pacienteId)
            ->where('purpose', self::FINALIDADE)
            ->whereNull('revoked_at');
    }
}
