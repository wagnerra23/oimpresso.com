<?php

declare(strict_types=1);

// @covers-us US-NFE-001 — certificado A1 vindo do Delphi: confere, grava no cofre, recusa outro CNPJ e não mostra segredo.

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Console\Commands\ReceberCertificadoDoDelphiCommand;

uses(Tests\TestCase::class);

/** MySQL-only · tenant fictício 98 × 99 (ADR 0358). O .pfx é gerado aqui, com CNPJ sintético. */
const RCD_CNPJ = '11222333000181'; // pii-allowlist (fictício)
const RCD_SENHA = 'Senh@-que-nao-pode-aparecer';

function rcdPfx(string $cnpj = RCD_CNPJ, int $dias = 365): string
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $csr = openssl_csr_new(['commonName' => 'EMPRESA TESTE LTDA:' . $cnpj], $key, ['digest_alg' => 'sha256']);
    $cert = openssl_csr_sign($csr, null, $key, $dias, ['digest_alg' => 'sha256']);
    openssl_pkcs12_export($cert, $pfx, $key, RCD_SENHA);

    return base64_encode($pfx);
}

/** @return array{0: int, 1: string} código de saída e texto impresso */
function rcdRodar(int $biz, string $entrada, bool $gravar): array
{
    $comando = new class($entrada) extends ReceberCertificadoDoDelphiCommand
    {
        public function __construct(private readonly string $entrada)
        {
            parent::__construct();
        }

        protected function lerEntrada(): string
        {
            return $this->entrada;
        }
    };
    app(Kernel::class)->registerCommand($comando);
    $codigo = Artisan::call('nfe:receber-certificado', ['business' => $biz, '--gravar' => $gravar]);

    return [$codigo, Artisan::output()];
}

function rcdEntrada(string $pfx, string $senha = RCD_SENHA): string
{
    return (string) json_encode(['pfx_base64' => $pfx, 'senha' => $senha]);
}

function rcdAtivos(int $biz): int
{
    return DB::table('nfe_certificados')->where('business_id', $biz)->where('ativo', true)->whereNull('deleted_at')->count();
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('nfe_certificados')) {
        $this->markTestSkipped('MySQL-only: precisa de business e nfe_certificados reais.');
    }
    DB::beginTransaction();
    Storage::fake('nfe_certs');
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    DB::table('nfe_certificados')->whereIn('business_id', [$this->biz, $this->outra])->update(['ativo' => false]);
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '11.222.333/0001-81']); // pii-allowlist (fictício)
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('sem --gravar só confere: nada no banco nem no cofre, e a saída não tem segredo', function () {
    $pfx = rcdPfx();
    [$codigo, $saida] = rcdRodar($this->biz, rcdEntrada($pfx), false);

    expect($codigo)->toBe(0)
        ->and($saida)->toContain('nada gravado')
        ->and($saida)->not->toContain(RCD_SENHA)
        ->and($saida)->not->toContain(substr($pfx, 0, 40))
        ->and(rcdAtivos($this->biz))->toBe(0)
        ->and(Storage::disk('nfe_certs')->allFiles())->toBe([]);
});

it('com --gravar guarda criptografado, só na empresa pedida, e repetir não duplica', function () {
    $entrada = rcdEntrada(rcdPfx());
    [$codigo, $saida] = rcdRodar($this->biz, $entrada, true);

    $linha = DB::table('nfe_certificados')->where('business_id', $this->biz)->where('ativo', true)->first();
    expect($codigo)->toBe(0)
        ->and($saida)->not->toContain(RCD_SENHA)
        ->and($linha->encrypted_password)->not->toContain(RCD_SENHA)
        ->and(Crypt::decryptString($linha->encrypted_password))->toBe(RCD_SENHA)
        ->and(rcdAtivos($this->outra))->toBe(0);

    [$codigo, $saida] = rcdRodar($this->biz, $entrada, true);
    expect($codigo)->toBe(0)
        ->and($saida)->toContain('Nada a fazer')
        ->and(DB::table('nfe_certificados')->where('business_id', $this->biz)->where('ativo', true)->value('id'))->toBe($linha->id);
});

it('aceita o certificado da matriz na filial (mesma raiz de CNPJ)', function () {
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '11222333000262']); // pii-allowlist (fictício)

    expect(rcdRodar($this->biz, rcdEntrada(rcdPfx()), true)[0])->toBe(0)
        ->and(rcdAtivos($this->biz))->toBe(1);
});

it('recusa certificado de outro CNPJ e empresa sem CNPJ', function () {
    [$codigo, $saida] = rcdRodar($this->biz, rcdEntrada(rcdPfx('99888777000166')), true); // pii-allowlist (fictício)
    expect($codigo)->toBe(1)->and($saida)->toContain('outro CNPJ');

    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '00.000.000/0000-00', 'tax_number_1' => null]); // pii-allowlist (padrão da coluna, zerado)
    [$codigo, $saida] = rcdRodar($this->biz, rcdEntrada(rcdPfx()), true);
    expect($codigo)->toBe(1)->and($saida)->toContain('sem CNPJ')
        ->and(rcdAtivos($this->biz))->toBe(0);
});

it('senha errada ou entrada vazia recusa sem repetir o que recebeu', function () {
    [$codigo, $saida] = rcdRodar($this->biz, rcdEntrada(rcdPfx(), 'cifrada-no-delphi'), true);
    expect($codigo)->toBe(1)
        ->and($saida)->toContain('incorreta')
        ->and($saida)->not->toContain('cifrada-no-delphi');

    expect(rcdRodar($this->biz, '', true)[0])->toBe(1)
        ->and(rcdAtivos($this->biz))->toBe(0);
});
