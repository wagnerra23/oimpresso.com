<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Documentos;

use Illuminate\Validation\ValidationException;
use Modules\Fisio\Contracts\CertificadoDoProfissional;
use Modules\Fisio\Entities\CertificadoProfissional;

/**
 * O A1 pessoal do fisioterapeuta (US-FISIO-090): guardar, remover, mostrar a situação e entregar à
 * assinatura. Antes de guardar, o PFX tem de abrir com a senha, ter chave privada e estar na
 * validade — senão 422 e nada é gravado.
 *
 * Leitura para assinar pode vir do portal (sem sessão): a consulta filtra empresa e usuário
 * explicitamente. Nada do certificado vai para log.
 */
class CertificadosDosProfissionais implements CertificadoDoProfissional
{
    public function carregar(int $businessId, int $userId): ?array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('fisio_professional_certificates')) {
            return null;
        }
        // SUPERADMIN: o PDF também sai pelo portal (sem sessão); empresa e usuário vêm do documento.
        $c = CertificadoProfissional::withoutGlobalScopes()->where('business_id', $businessId)->where('user_id', $userId)->first();
        if ($c === null || ($c->valid_until !== null && $c->valid_until->isPast())) {
            return null;
        }
        $pfx = base64_decode((string) $c->pfx, true);

        return $pfx === false ? null : ['pfx' => $pfx, 'senha' => (string) $c->senha];
    }

    /** @return array{titular: string, valido_ate: ?string}|null */
    public function situacao(int $businessId, int $userId): ?array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('fisio_professional_certificates')) {
            return null;
        }
        $c = CertificadoProfissional::query()->where('business_id', $businessId)->where('user_id', $userId)->first();

        return $c === null ? null : ['titular' => $c->titular, 'valido_ate' => $c->valid_until?->format('d/m/Y')];
    }

    /**
     * @return array{titular: string, valido_ate: ?string}
     *
     * @throws ValidationException
     */
    public function guardar(int $businessId, int $userId, string $pfx, string $senha): array
    {
        $certs = [];
        if (! @openssl_pkcs12_read($pfx, $certs, $senha) || empty($certs['cert']) || empty($certs['pkey'])) {
            throw ValidationException::withMessages(['arquivo' => 'O arquivo não abriu com essa senha. Confira o .pfx do e-CPF e a senha.']);
        }
        $info = openssl_x509_parse($certs['cert']) ?: [];
        $ate = (int) ($info['validTo_time_t'] ?? 0);
        if ($ate < time()) {
            throw ValidationException::withMessages(['arquivo' => 'Este certificado está vencido.']);
        }
        $titular = AssinaturaPdf::nomeDoTitular((string) ($info['subject']['CN'] ?? '')) ?? 'Certificado ICP-Brasil';

        CertificadoProfissional::query()->updateOrCreate(
            ['business_id' => $businessId, 'user_id' => $userId],
            ['pfx' => base64_encode($pfx), 'senha' => $senha, 'titular' => mb_substr($titular, 0, 200), 'valid_until' => date('Y-m-d H:i:s', $ate)],
        );

        return ['titular' => $titular, 'valido_ate' => date('d/m/Y', $ate)];
    }

    public function remover(int $businessId, int $userId): void
    {
        CertificadoProfissional::query()->where('business_id', $businessId)->where('user_id', $userId)->delete();
    }
}
