<?php
// @covers-us US-USER-001

declare(strict_types=1);

use App\Media;
use App\Services\Arquivos\LinkDeArquivo;
use App\Transaction;
use App\User;
use App\Variation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/** Anexos e arquivos enviados saem pelo sistema, para quem é da empresa dona. Teste 98 x 99 (ADR 0358). */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt')) {
        $this->markTestSkipped('Schema MySQL ausente — rode com DB_CONNECTION=mysql.');
    }
    $this->seededTenant();
    DB::table('business')->whereIn('id', [98, 99])->update(['is_active' => 1]);
    $this->pessoa = fn (int $empresa, array $mais = []): User => User::findOrFail(User::factory()->create($mais + ['business_id' => $empresa, 'status' => 'active', 'allow_login' => 1,
        'user_type' => 'user', 'username' => 'arq'.uniqid(), 'password' => Hash::make('Senha-atual-1')])->id);
    $this->eu = ($this->pessoa)(98);
    $this->outra = ($this->pessoa)(99);
    $this->criados = [];
    $this->arquivo = function (string $pasta, string $conteudo = 'conteudo', string $fim = '.txt'): string {
        $nome = time().'_'.random_int(1000, 9999999).'_teste'.$fim;
        @mkdir(public_path('uploads/'.$pasta), 0775, true);
        file_put_contents($this->criados[] = public_path('uploads/'.$pasta.'/'.$nome), $conteudo);

        return $nome;
    };
    $this->venda = fn (array $mais): int => DB::table('transactions')->insertGetId($mais + ['business_id' => 98, 'location_id' => DB::table('business_locations')->where('business_id', 98)->value('id'),
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => now(), 'final_total' => 10, 'created_by' => $this->eu->id]);
    $this->abrir = function (string $caminho, ?User $quem) {
        app('auth')->forgetGuards();
        session()->flush();

        return $quem === null ? $this->get($caminho) : $this->actingAs($quem)->get($caminho);
    };
});

afterEach(function () {
    foreach ($this->criados ?? [] as $a) {
        @unlink($a);
        @rmdir(dirname($a));
    }
});

it('o anexo da venda e o do pagamento abrem para a empresa dona', function () {
    $daVenda = ($this->arquivo)('documents');
    $doPagamento = ($this->arquivo)('documents');
    $venda = ($this->venda)(['document' => $daVenda]);
    DB::table('transaction_payments')->insert(['transaction_id' => $venda, 'business_id' => 98, 'amount' => 1, 'method' => 'cash', 'created_by' => $this->eu->id, 'document' => $doPagamento]);

    foreach ([$daVenda, $doPagamento] as $nome) {
        ($this->abrir)('/uploads/documents/'.$nome, $this->eu)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        ($this->abrir)('/uploads/documents/'.$nome, $this->outra)->assertNotFound();
        ($this->abrir)('/uploads/documents/'.$nome, null)->assertRedirect('/login');
    }
});

it('foto de produto é da vitrine; os outros arquivos são da empresa', function () {
    $foto = ($this->arquivo)('media');
    $anexo = ($this->arquivo)('media');
    $grava = fn (string $nome, string $de, int $id) => Media::create(['business_id' => 98, 'file_name' => $nome, 'uploaded_by' => $this->eu->id, 'model_type' => $de, 'model_id' => $id]);
    $grava($foto, Variation::class, 1);
    $grava($anexo, Transaction::class, ($this->venda)([]));

    ($this->abrir)('/uploads/media/'.$foto, null)->assertOk();
    ($this->abrir)('/uploads/media/'.$anexo, null)->assertRedirect('/login');
    ($this->abrir)('/uploads/media/'.$anexo, $this->outra)->assertNotFound();
    ($this->abrir)('/uploads/media/'.$anexo, $this->eu)->assertOk();
});

it('o cliente do portal abre só o que é das compras dele', function () {
    $contato = fn () => DB::table('contacts')->insertGetId(['business_id' => 98, 'type' => 'customer', 'name' => 'Cliente', 'mobile' => '1', 'contact_id' => 'A'.uniqid(), 'created_by' => $this->eu->id]);
    [$dele, $deOutro] = [$contato(), $contato()];
    $cliente = ($this->pessoa)(98, ['user_type' => 'user_customer', 'crm_contact_id' => $dele]);
    $meu = ($this->arquivo)('documents');
    $alheio = ($this->arquivo)('documents');
    ($this->venda)(['document' => $meu, 'contact_id' => $dele]);
    ($this->venda)(['document' => $alheio, 'contact_id' => $deOutro]);

    ($this->abrir)('/uploads/documents/'.$meu, $cliente)->assertOk();
    ($this->abrir)('/uploads/documents/'.$alheio, $cliente)->assertNotFound();
});

it('arquivo sem dono conhecido, ou de outra pasta, não sai por endereço', function () {
    $solto = ($this->arquivo)('documents');
    $interno = ($this->arquivo)('interno-teste');
    ($this->abrir)('/uploads/documents/'.$solto, $this->eu)->assertNotFound();
    ($this->abrir)('/uploads/interno-teste/'.$interno, $this->eu)->assertNotFound();
    ($this->abrir)('/uploads/interno-teste/'.$interno, null)->assertRedirect('/login');
    ($this->abrir)('/uploads/documents/..%2f'.$solto, $this->eu)->assertNotFound();
});

it('página enviada como anexo baixa em vez de abrir', function () {
    $nome = ($this->arquivo)('documents', '<html><script>1</script></html>', '.html');
    ($this->venda)(['document' => $nome]);
    expect(($this->abrir)('/uploads/documents/'.$nome, $this->eu)->assertOk()->headers->get('Content-Disposition'))->toContain('attachment');
});

it('o servidor web só entrega direto as imagens públicas', function () {
    $regras = (string) file_get_contents(public_path('.htaccess'));
    preg_match('/^\s*RewriteRule (\S+) index\.php \[L\]$/m', $regras, $m);
    $repassa = fn (string $c): bool => preg_match('~'.$m[1].'~', $c) === 1;
    foreach (['uploads/img/a.png', 'uploads/business_logos/a.png', 'uploads/invoice_logos/a.png', 'uploads/cms/logo.png', 'uploads/sample_files/a.xlsx', 'uploads/logo.png', 'build-inertia/a.js'] as $direto) {
        expect($repassa($direto))->toBeFalse($direto);
    }
    foreach (['uploads/media/a.jpg', 'uploads/documents/a.pdf', 'uploads/temp/a.xlsx', 'uploads/qualquer/1/a.txt', 'uploads/a.json', 'uploads/imgs/a.png'] as $conferido) {
        expect($repassa($conferido))->toBeTrue($conferido);
    }
    expect(strpos($regras, $m[0]))->toBeLessThan((int) strpos($regras, '# Send Requests To Front Controller'));
    expect(route('arquivo.enviado', ['media', 'a.jpg'], false))->toBe('/uploads/media/a.jpg');
});

it('o link que o sistema manda para quem não tem login abre até o prazo, e só o arquivo da empresa', function () {
    $prova = ($this->arquivo)('media');
    Media::create(['business_id' => 98, 'file_name' => $prova, 'uploaded_by' => $this->eu->id, 'model_type' => Transaction::class, 'model_id' => ($this->venda)([])]);
    $endereco = url('/uploads/media/'.$prova);
    $link = LinkDeArquivo::paraQuemRecebe($endereco, 98);

    expect($link)->toContain('signature=')->and(LinkDeArquivo::paraQuemRecebe($endereco, 99))->toBe($endereco)
        ->and(LinkDeArquivo::paraQuemRecebe('https://outro.test/uploads/media/'.$prova, 98))->toBe('https://outro.test/uploads/media/'.$prova);
    ($this->abrir)($link, null)->assertOk();
    ($this->abrir)(str_replace($prova, 'x'.$prova, $link), null)->assertRedirect('/login');
    $this->travel(LinkDeArquivo::DIAS + 1)->days();
    ($this->abrir)($link, null)->assertRedirect('/login');
});
