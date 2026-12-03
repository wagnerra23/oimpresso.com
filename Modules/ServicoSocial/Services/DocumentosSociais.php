<?php

namespace Modules\ServicoSocial\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\ServicoSocial\Entities\Documento;

/**
 * Estudo social e parecer social no padrão CFESS (US-SS-002). Só o assistente social do caso
 * escreve, lê e assina; assinado com ICP-Brasil, o documento não muda mais.
 */
class DocumentosSociais
{
    public function __construct(
        private readonly ServicoSocialAcesso $acesso,
        private readonly AssinaturaIcpBrasil $icp,
        private readonly Auditar $auditar,
    ) {}

    /** @param array<string, mixed> $campos */
    public function criar(Plano $plano, Authenticatable $user, string $tipo, array $campos): Documento
    {
        $this->exigirAssistenteSocial($plano, $user);
        $doc = Documento::query()->create([
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'paciente_id' => $plano->paciente_id,
            'tipo' => $tipo, 'campos' => $this->limpar($tipo, $campos), 'autor_user_id' => (int) $user->getAuthIdentifier(),
        ]);
        $this->auditar->registrar((int) $plano->business_id, $user, 'documento_criado', (int) $plano->id, 'documento', (int) $doc->id, ['tipo' => $tipo]);

        return $doc;
    }

    /** @param array<string, mixed> $campos */
    public function atualizar(Plano $plano, Documento $doc, Authenticatable $user, array $campos): Documento
    {
        $this->exigirAssistenteSocial($plano, $user);
        if ($doc->assinado()) {
            throw ValidationException::withMessages(['campos' => 'Documento assinado não muda mais: faça um novo.']);
        }
        $doc->fill(['campos' => $this->limpar($doc->tipo, $campos)])->save();
        $this->auditar->registrar((int) $plano->business_id, $user, 'documento_alterado', (int) $plano->id, 'documento', (int) $doc->id);

        return $doc;
    }

    /** O documento exato que o assistente social assina. */
    public function documento(Documento $doc, string $cressNumero, string $cressRegiao, string $uf): string
    {
        $rotulos = Documento::camposDoTipo($doc->tipo);

        return (string) json_encode([
            'documento' => 'servico_social.'.$doc->tipo,
            'id' => $doc->id,
            'titulo' => (string) config("servicosocial.documentos.{$doc->tipo}.rotulo", $doc->tipo),
            'profissional' => ['conselho' => 'CRESS', 'registro' => $cressNumero, 'regiao' => $cressRegiao, 'uf' => $uf],
            'campos' => collect($rotulos)->map(fn ($rotulo, $k) => ['campo' => $rotulo, 'texto' => (string) ($doc->campos[$k] ?? '')])->values()->all(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    public function assinar(Plano $plano, Documento $doc, Authenticatable $user, string $cms): Documento
    {
        $this->exigirAssistenteSocial($plano, $user);
        if ($doc->assinado()) {
            throw ValidationException::withMessages(['assinatura' => 'Este documento já foi assinado.']);
        }
        $perfil = $this->acesso->perfilAtivo($user, (int) $plano->business_id);
        abort_if($perfil === null, 403);
        $texto = $this->documento($doc, $perfil->cress_numero, $perfil->cress_regiao, $perfil->uf);
        try {
            $cert = $this->icp->verificar($texto, $cms);
        } catch (ValidationException $e) {
            $this->auditar->registrar((int) $plano->business_id, $user, 'assinatura_recusada', (int) $plano->id, 'documento', (int) $doc->id);

            throw $e;
        }

        return DB::transaction(function () use ($plano, $doc, $user, $perfil, $texto, $cms, $cert) {
            $a = $this->icp->registrar((int) $plano->business_id, 'documento', (int) $doc->id, 'assistente_social', $user,
                ['conselho' => 'CRESS', 'registro' => $perfil->cress_numero, 'uf' => $perfil->uf], $texto, $cms, $cert);
            $doc->fill(['assinatura_id' => $a->id, 'documento_hash' => $a->documento_hash, 'assinado_em' => now()])->save();
            $this->auditar->registrar((int) $plano->business_id, $user, 'documento_assinado', (int) $plano->id, 'documento', (int) $doc->id);

            return $doc;
        });
    }

    private function exigirAssistenteSocial(Plano $plano, Authenticatable $user): void
    {
        abort_unless($this->acesso->podeEscreverNoCaso($plano, $user), 403, 'Só o assistente social do caso, com perfil CRESS ativo e o CRESS conferido.');
    }

    /** @param array<string, mixed> $campos @return array<string, string> */
    private function limpar(string $tipo, array $campos): array
    {
        $saida = [];
        foreach (array_keys(Documento::camposDoTipo($tipo)) as $k) {
            $saida[$k] = mb_substr(trim((string) ($campos[$k] ?? '')), 0, 20000);
        }

        return $saida;
    }
}
