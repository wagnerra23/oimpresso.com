<?php
// @covers-us US-WA-330

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Http\Controllers\Admin\ChannelsController;
use Modules\Whatsapp\Jobs\TranscribeAudioJob;
use Modules\Whatsapp\Services\Audio\Contracts\AudioTranscriber;
use Tests\Support\WithSeededTenant;

/**
 * Transcrição de áudio por canal de atendimento (US-WA-330) — decisão [W] 2026-12-11:
 * "preciso por canal de atendimento. Cada cliente vai pagar pelo uso" e "não misture os módulos".
 *
 * Âncora: SPEC US-WA-330 e `Channels/Show.casos.md` UC-CNLD-07.
 * Tenant 98 contra 99 (ADR 0358). Transcritor falso. ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('whatsapp_transcricao_usos')) {
        $this->markTestSkipped('Requer MySQL com a tabela de uso da transcrição.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $user = \App\User::factory()->create(['business_id' => $this->biz->id]);
    $this->actingAs($user);
    session(['user.business_id' => $this->biz->id, 'user.id' => $user->id]);
    Storage::fake('public');
    Storage::fake('whatsapp_midia');

    $this->canal = fn (int $biz, string $rotulo) => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => $rotulo,
        'type' => Channel::TYPE_WHATSAPP_BAILEYS, 'status' => 'active',
        'display_identifier' => '+55 47 3'.random_int(100, 999).'-'.random_int(1000, 9999),
    ]);
    $this->audio = function (int $biz, int $canalId, int $segundos) {
        $conv = (int) DB::table('conversations')->insertGetId([
            'business_id' => $biz, 'channel_id' => $canalId, 'customer_external_id' => '+5547'.random_int(900000000, 999999999),
            'contact_name' => 'Fulano', 'status' => 'open', 'is_blocked' => false, 'last_message_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $arquivo = "whatsapp/{$biz}/teste/".Str::uuid().'.ogg';
        Storage::disk('public')->put($arquivo, 'audio-falso');

        return Message::query()->withoutGlobalScopes()->create([
            'business_id' => $biz, 'conversation_id' => $conv, 'direction' => 'inbound', 'provider' => Channel::TYPE_WHATSAPP_BAILEYS,
            'type' => 'audio', 'status' => 'received', 'media_url' => $arquivo, 'media_mime' => 'audio/ogg', 'media_duration_s' => $segundos,
        ]);
    };
    $this->transcritor = new class implements AudioTranscriber {
        public int $chamadas = 0;

        public function transcribe(string $absolutePath, string $language = 'pt'): string
        {
            $this->chamadas++;

            return 'quero saber do meu pedido';
        }
    };
    $this->ligar = fn (int $canalId, bool $ligado) => app(ChannelsController::class)
        ->transcricao(Request::create("/atendimento/canais/{$canalId}/transcricao", 'PATCH', ['ligado' => $ligado]), $canalId);
});

it('UC-CNLD-07 · US-WA-330 · só o canal ligado transcreve, e cada áudio conta uma vez no uso do canal', function () {
    $ligado = ($this->canal)($this->biz->id, 'Comercial');
    $desligado = ($this->canal)($this->biz->id, 'Suporte');
    expect((bool) $desligado->fresh()->transcreve_audio)->toBeFalse(); // nasce desligado

    ($this->ligar)($ligado->id, true);
    $canal = $ligado->fresh();
    expect($canal->transcreve_audio)->toBeTrue()
        ->and($canal->transcreve_audio_alterado_em)->not->toBeNull()
        ->and((int) $canal->transcreve_audio_alterado_por)->toBe((int) session('user.id'));

    $noLigado = ($this->audio)($this->biz->id, $ligado->id, 75);
    $noDesligado = ($this->audio)($this->biz->id, $desligado->id, 30);
    expect(TranscribeAudioJob::canalTranscreve($this->biz->id, (int) $noLigado->conversation_id))->toBeTrue()
        ->and(TranscribeAudioJob::canalTranscreve($this->biz->id, (int) $noDesligado->conversation_id))->toBeFalse();

    (new TranscribeAudioJob($this->biz->id, $noLigado->id))->handle($this->transcritor);
    (new TranscribeAudioJob($this->biz->id, $noDesligado->id))->handle($this->transcritor);
    // retry do mesmo áudio não cobra duas vezes
    (new TranscribeAudioJob($this->biz->id, $noLigado->id))->handle($this->transcritor);

    expect($noLigado->fresh()->media_transcription)->toBe('quero saber do meu pedido')
        ->and($noDesligado->fresh()->media_transcription)->toBeNull()
        ->and($this->transcritor->chamadas)->toBe(2);

    expect(TranscribeAudioJob::usoDoMes($this->biz->id, $ligado->id))->toBe(['audios' => 1, 'segundos' => 75, 'sem_duracao' => 0])
        ->and(TranscribeAudioJob::usoDoMes($this->biz->id, $desligado->id))->toBe(['audios' => 0, 'segundos' => 0, 'sem_duracao' => 0]);

    // desligar para de transcrever o próximo áudio, inclusive job que já estava na fila
    ($this->ligar)($ligado->id, false);
    $depois = ($this->audio)($this->biz->id, $ligado->id, 20);
    (new TranscribeAudioJob($this->biz->id, $depois->id))->handle($this->transcritor);
    expect($depois->fresh()->media_transcription)->toBeNull()
        ->and(TranscribeAudioJob::usoDoMes($this->biz->id, $ligado->id)['audios'])->toBe(1);
});

it('UC-CNLD-07 · US-WA-330 · canal e conversa de outra empresa não ligam nem transcrevem', function () {
    $alheio = ($this->canal)($this->outra->id, 'Comercial');

    expect(fn () => ($this->ligar)($alheio->id, true))->toThrow(ModelNotFoundException::class);
    expect((bool) $alheio->fresh()->transcreve_audio)->toBeFalse();

    // mesmo com o canal da outra empresa ligado, a conversa dela não passa na checagem da minha empresa
    DB::table('channels')->where('id', $alheio->id)->update(['transcreve_audio' => true]);
    $audio = ($this->audio)($this->outra->id, $alheio->id, 10);
    expect(TranscribeAudioJob::canalTranscreve($this->biz->id, (int) $audio->conversation_id))->toBeFalse()
        ->and(TranscribeAudioJob::canalTranscreve($this->outra->id, (int) $audio->conversation_id))->toBeTrue();
});

it('UC-CNLD-07 · US-WA-330 · a transcrição não olha o pacote da empresa (não mistura módulos)', function () {
    $job = (string) file_get_contents(base_path('Modules/Whatsapp/Jobs/TranscribeAudioJob.php'));
    $download = (string) file_get_contents(base_path('Modules/Whatsapp/Jobs/DownloadMediaJob.php'));

    expect($job)->not->toContain('AnaliseDeTerceiros')
        ->and($download)->not->toContain('AnaliseDeTerceiros')
        ->and($download)->toContain('TranscribeAudioJob::canalTranscreve($this->businessId, (int) $message->conversation_id)');
});
