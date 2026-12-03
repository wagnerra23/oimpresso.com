<?php

declare(strict_types=1);
// @covers-us US-LC-018
// Cobre C3-05 (aba Comercialização do plano VivaFibro · ADR 0472 · Res. CFM 1.821/2007).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\AssinaturaDocumento;
use Modules\LinhaCuidado\Services\Assinatura\Drivers\AssinadorDeTeste;
use Modules\LinhaCuidado\Services\Assinatura\Drivers\CmsDestacadoIcpBrasil;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\LinhaCuidado\Tests\Support\ProfissionaisFixtures as P;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\Secao;
use Modules\ServicoSocial\Services\ServicoSocialAcesso as SS;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Assinatura ICP-Brasil do laudo conjunto e do prontuário (US-LC-018 · ADR 0472). O documento
 * assinado guarda o hash; alterar depois invalida a assinatura e o documento só volta a valer com
 * nova versão assinada. O fornecedor é o driver de teste (fora de produção); o driver A1/A3 é
 * provado com um certificado gerado aqui, sem rede. ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (! P::tabelasProntas() || ! Schema::hasTable('ss_laudos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do LinhaCuidado, do ServicoSocial e do Fisio (ADR 0358).');
    }
    config(['linhacuidado.conselho.exigir_conferencia' => true, 'linhacuidado.assinatura.driver' => 'teste']);
    $this->b98 = (int) $this->seededTenant()->id;
    P::pacotes([SS::PACOTE, LC::PACOTE], [$this->b98]);

    $this->as = $this->usuarioComPermissoes([SS::PERMISSAO, LC::PERMISSAO], $this->seededTenant());
    $this->plano = P::plano($this->b98, (int) F::paciente($this->b98, (int) $this->as->id)->id);
    P::membro($this->plano, $this->as, 'assistente_social', 'CRESS');
    $this->cress = P::registro($this->as, 'CRESS');

    // Laudo concluído: seção do serviço social assinada e conclusão fechada (o fluxo do US-SS-003).
    // SUPERADMIN: fixture grava na empresa 98.
    $this->laudo = Laudo::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'plano_id' => $this->plano->id,
        'paciente_id' => $this->plano->paciente_id, 'conclusao_texto' => 'Conclusão conjunta fictícia.', 'conclusao_respostas' => [],
        'conclusao_travada_em' => now(), 'concluido_em' => now(),
    ]);
    // SUPERADMIN: idem.
    Secao::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'laudo_id' => $this->laudo->id, 'profissao' => 'assistente_social',
        'texto' => 'Seção fictícia do serviço social.', 'documento_hash' => hash('sha256', 'secao'), 'assinada_em' => now(),
    ]);
    $this->url = "/assinaturas/servicosocial-laudo/{$this->laudo->id}";
});

it('C3-05 · laudo assinado: alterar depois invalida a assinatura e exige nova versão', function () {
    P::como($this, $this->as);
    $v1 = $this->get("{$this->url}/documento")->assertOk()->getContent();
    $this->getJson($this->url)->assertOk()->assertJson(['situacao' => 'sem_assinatura']);

    $this->postJson($this->url, ['assinatura' => AssinadorDeTeste::assinar($v1)])->assertCreated()->assertJson(['versao' => 1, 'documento_hash' => hash('sha256', $v1)]);
    $this->getJson($this->url)->assertOk()->assertJson(['situacao' => 'valida', 'versao' => 1, 'exige_nova_versao' => false]);
    // A mesma versão não se assina duas vezes.
    $this->postJson($this->url, ['assinatura' => AssinadorDeTeste::assinar($v1)])->assertStatus(422);

    // O laudo muda depois de assinado (por fora da tela — o Model já recusa): a assinatura cai.
    DB::table('ss_laudos')->where('id', $this->laudo->id)->update(['conclusao_texto' => 'Conclusão alterada depois da assinatura.']);
    $this->getJson($this->url)->assertOk()->assertJson(['situacao' => 'invalidada', 'versao' => 1, 'exige_nova_versao' => true]);
    expect(AssinaturaDocumento::query()->where('alvo', 'servicosocial-laudo')->where('versao', 1)->firstOrFail()->invalidada_em)->not->toBeNull();

    // A assinatura antiga não serve para o documento novo; só uma nova versão assinada.
    $this->postJson($this->url, ['assinatura' => AssinadorDeTeste::assinar($v1)])->assertStatus(422);
    $v2 = $this->get("{$this->url}/documento")->assertOk()->getContent();
    expect($v2)->not->toBe($v1);
    $this->postJson($this->url, ['assinatura' => AssinadorDeTeste::assinar($v2)])->assertCreated()->assertJson(['versao' => 2]);
    $this->getJson($this->url)->assertOk()->assertJson(['situacao' => 'valida', 'versao' => 2]);

    // A versão 1 fica na trilha, invalidada; nada de texto clínico na tabela, só hash.
    $versoes = AssinaturaDocumento::query()->where('alvo', 'servicosocial-laudo')->where('alvo_id', $this->laudo->id)->orderBy('versao')->get();
    expect($versoes->pluck('versao')->all())->toBe([1, 2])
        ->and($versoes[0]->valida())->toBeFalse()
        ->and($versoes[1]->valida())->toBeTrue()
        ->and($versoes[1]->documento_hash)->toBe(hash('sha256', $v2))
        ->and(json_encode(DB::table('lc_assinaturas')->where('alvo_id', $this->laudo->id)->get()))->not->toContain('Conclusão alterada');
});

it('C3-05 · a assinatura é imutável e não se apaga', function () {
    P::como($this, $this->as);
    $doc = $this->get("{$this->url}/documento")->assertOk()->getContent();
    $this->postJson($this->url, ['assinatura' => AssinadorDeTeste::assinar($doc)])->assertCreated();
    $a = AssinaturaDocumento::query()->where('alvo_id', $this->laudo->id)->firstOrFail();

    expect(fn () => $a->fill(['documento_hash' => str_repeat('0', 64)])->save())->toThrow(LogicException::class);
    expect(fn () => $a->delete())->toThrow(LogicException::class);
});

it('C3-05 · sem o conselho conferido não assina; fora da equipe é 404', function () {
    P::como($this, $this->as);
    $doc = $this->get("{$this->url}/documento")->assertOk()->getContent();
    DB::table('lc_registros_conselho')->where('id', $this->cress->id)->update(['situacao' => 'suspenso']);
    $this->postJson($this->url, ['assinatura' => AssinadorDeTeste::assinar($doc)])->assertForbidden();
    expect(AssinaturaDocumento::query()->where('alvo_id', $this->laudo->id)->count())->toBe(0);

    $fora = $this->usuarioComPermissoes([SS::PERMISSAO, LC::PERMISSAO], $this->seededTenant());
    P::como($this, $fora);
    $this->get("{$this->url}/documento")->assertNotFound();
    $this->getJson($this->url)->assertNotFound();
});

it('C3-05 · fornecedor em nuvem sem contrato recusa; o A1/A3 confere o .p7s byte a byte e exige a cadeia ICP-Brasil', function () {
    config(['linhacuidado.assinatura.driver' => 'nuvem']);
    P::como($this, $this->as);
    $doc = $this->get("{$this->url}/documento")->assertOk()->getContent();
    $this->postJson($this->url, ['assinatura' => 'qualquer'])->assertStatus(422)->assertJsonValidationErrors('assinatura');

    // Certificado de teste com emissor "ICP-Brasil" gerado aqui (nunca um certificado real).
    $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $csr = openssl_csr_new(['commonName' => 'Profissional Fictício:00000000000', 'organizationName' => 'ICP-Brasil', 'countryName' => 'BR'], $chave);
    $cert = openssl_csr_sign($csr, null, $chave, 30);
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'c3-icp-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents("{$dir}/doc", $doc);
    expect(openssl_cms_sign("{$dir}/doc", "{$dir}/sig", $cert, $chave, [], OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED, OPENSSL_ENCODING_DER))->toBeTrue();
    $p7s = base64_encode((string) file_get_contents("{$dir}/sig"));
    @unlink("{$dir}/doc");
    @unlink("{$dir}/sig");
    @rmdir($dir);

    $a1a3 = app(CmsDestacadoIcpBrasil::class);
    expect($a1a3->verificarCom($doc, $p7s, '', 'ICP-Brasil')['titular'])->toBe('Profissional Fictício:00000000000');
    expect(fn () => $a1a3->verificarCom($doc.' ', $p7s, '', 'ICP-Brasil'))->toThrow(ValidationException::class);
    expect(fn () => $a1a3->verificarCom($doc, $p7s, '', 'Outra AC'))->toThrow(ValidationException::class);

    // Padrão: sem a cadeia da AC Raiz configurada, o a1a3 recusa — o autoassinado acima não passa.
    config(['linhacuidado.assinatura.driver' => 'a1a3', 'linhacuidado.assinatura.cadeia' => '', 'linhacuidado.assinatura.exigir_cadeia' => true]);
    $this->postJson($this->url, ['assinatura' => $p7s])->assertStatus(422)->assertJsonValidationErrors('assinatura');
    expect(AssinaturaDocumento::query()->where('alvo_id', $this->laudo->id)->count())->toBe(0);

    // Desligada a exigência (só fora de produção), grava — e marca que a cadeia NÃO foi conferida.
    config(['linhacuidado.assinatura.exigir_cadeia' => false]);
    $this->postJson($this->url, ['assinatura' => $p7s])->assertCreated()->assertJson(['versao' => 1]);
    $a = AssinaturaDocumento::query()->where('alvo_id', $this->laudo->id)->firstOrFail();
    expect($a->fornecedor)->toBe('a1a3')->and($a->cadeia_verificada)->toBeFalse();
});

it('C3-05 · laudo ainda não concluído não recebe a assinatura final; sem a permissão do Serviço Social, 403', function () {
    // SUPERADMIN: fixture na empresa 98 — um 2º laudo, aberto.
    $aberto = Laudo::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'plano_id' => $this->plano->id,
        'paciente_id' => $this->plano->paciente_id, 'conclusao_respostas' => [],
    ]);
    // SUPERADMIN: idem.
    Secao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'laudo_id' => $aberto->id, 'profissao' => 'assistente_social']);
    P::como($this, $this->as);
    $this->get("/assinaturas/servicosocial-laudo/{$aberto->id}/documento")->assertStatus(422);

    $semSs = $this->usuarioComPermissoes([LC::PERMISSAO], $this->seededTenant());
    P::membro($this->plano, $semSs, 'assistente_social', 'CRESS');
    P::como($this, $semSs);
    $this->get("{$this->url}/documento")->assertForbidden();
});
