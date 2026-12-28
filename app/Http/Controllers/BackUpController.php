<?php

namespace App\Http\Controllers;

use App\Backup\CopiaDeFora;
use App\Jobs\RunBackupJob;
use App\Utils\Util;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Storage;

class BackUpController extends Controller
{
    /**
     * Nome de arquivo aceito em download/delete. O disco de backup é
     * `public/uploads` (config/filesystems.php: local => public_path('uploads')),
     * então qualquer `..` aqui alcança arquivos de OUTROS tenants — Tier 0.
     */
    private const NOME_VALIDO = '/^[A-Za-z0-9_\-\.]+\.zip$/';

    /**
     * All Utils instance.
     */
    protected $commonUtil;

    public function __construct(Util $commonUtil)
    {
        $this->commonUtil = $commonUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (! auth()->user()->can('backup')) {
            abort(403, 'Unauthorized action.');
        }

        // Cutover (Onda 5, [W] 2026-12-22): a flag `useV2BackupIndex`, a env `MWART_BACKUP_INDEX`
        // e o Blade `backup.index` saíram. Rollback = reverter o PR.
        return $this->renderInertia();
    }

    /**
     * Onda 3 — render Inertia da tela Backup/Index.
     *
     * `backups` vai sob Inertia::defer: listar + size() + lastModified() por arquivo custa I/O
     * de disco, e a rule de Pages manda deferir prop cara. O resto e barato e vai eager.
     */
    private function renderInertia()
    {
        $diskName = config('backup.backup.destination.disks')[0];
        $pasta = str_replace(chr(92), '/', (string) config('backup.backup.name'));
        $remotos = array_values(array_filter((array) config('backup.backup.destination.disks'), fn ($d) => config("filesystems.disks.{$d}.driver") !== 'local'));
        $ehRemoto = $remotos !== [];
        $diskName = $remotos[0] ?? $diskName;
        $podeEscrever = config('app.env') !== 'demo';

        return Inertia::render('Backup/Index', [
            'destino' => [
                'disk' => $diskName,
                'remoto' => $ehRemoto,
                'pasta' => $ehRemoto ? $pasta : 'public/uploads/'.$pasta,
                'fora' => CopiaDeFora::estado(),
            ],
            'retencao' => [
                'estrategia' => class_basename((string) config('backup.cleanup.strategy')),
                'manter' => 5,
            ],
            'cron' => $podeEscrever ? $this->commonUtil->getCronJobCommand() : '',
            'agendado_ok' => $this->agendadoRodouNaJanela(),
            'falhou_em' => Cache::get(RunBackupJob::CHAVE_FALHA),
            'pode' => [
                'gerar' => $podeEscrever,
                'baixar' => $podeEscrever,
                'excluir' => $podeEscrever,
                'motivo' => $podeEscrever ? null : 'Desabilitado em ambiente de demonstracao.',
            ],
            'backups' => Inertia::defer(fn () => $this->listarParaTela()),
        ]);
    }

    /**
     * Lista os .zip com o que a tela mostra, do mais novo pro mais velho.
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    private function listarParaTela()
    {
        $disk = Storage::disk(config('backup.backup.destination.disks')[0]);

        $linhas = [];
        foreach ($this->arquivosZip() as $f) {
            $ts = $disk->lastModified($f);
            $bytes = $disk->size($f);
            $linhas[] = [
                'file_name' => basename($f),
                'file_size' => $bytes,
                'file_size_human' => humanFilesize($bytes),
                'last_modified' => date('c', $ts),
                'origem' => $this->ehAgendado($f, $ts) ? 'agendado' : 'manual',
            ];
        }

        usort($linhas, fn ($a, $b) => strcmp($b['last_modified'], $a['last_modified']));

        // Paginador de UMA pagina — nao e teatro: a retencao LIMITA a lista (config
        // `backup.cleanup`), entao o total cabe sempre numa pagina. O DataTable shared
        // (PT-01 slot 5) pede PaginatorShape; devolver o formato real evita que a tela
        // invente paginacao no cliente.
        return new LengthAwarePaginator(
            $linhas,
            count($linhas),
            max(count($linhas), 1),
            1,
            ['path' => url('backup')]
        );
    }

    /**
     * O agendado rodou na janela recente? Derivado do ARQUIVO que apareceu, nunca do cron
     * parseado — anti-hook do charter.
     */
    private function agendadoRodouNaJanela()
    {
        $disk = Storage::disk(config('backup.backup.destination.disks')[0]);
        $limite = time() - (27 * 3600);

        foreach ($this->arquivosZip() as $f) {
            $ts = $disk->lastModified($f);
            if ($ts >= $limite && $this->ehAgendado($f, $ts)) {
                return true;
            }
        }

        return false;
    }

    /**
     * O zip veio do agendamento? Vale a hora em que o backup COMEÇOU, que o spatie grava no nome
     * (`2026-12-22-01-32-11.zip`), até 15 minutos depois do horário agendado: o cron atrasa um
     * ou dois minutos, e um pedido manual às 01:10 ou 01:50 não é do agendamento. Nome fora do
     * padrão: resta a data de modificação.
     */
    private function ehAgendado(string $arquivo, int $modificadoEm): bool
    {
        $inicio = preg_match('/^\d{4}-\d{2}-\d{2}-(\d{2})-(\d{2})-\d{2}\.zip$/', basename($arquivo), $m) === 1
            ? (int) $m[1] * 60 + (int) $m[2]
            : (int) date('H', $modificadoEm) * 60 + (int) date('i', $modificadoEm);

        [$h, $min] = array_map('intval', explode(':', (string) config('backup.agendado_as', '01:30')));
        $atraso = $inicio - ($h * 60 + $min);

        return $atraso >= 0 && $atraso <= 15;
    }

    /**
     * POST /backup — pede um backup. Só POST: um GET deixaria um link externo disparar o pedido.
     */
    public function store()
    {
        if (! auth()->user()->can('backup')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            //Disable in demo
            $notAllowed = $this->commonUtil->notAllowedInDemo();
            if (! empty($notAllowed)) {
                return $notAllowed;
            }

            // Onda 2: sai da requisicao. O worker da fila `backups` (agendado em
            // app/Console/Kernel.php) executa o backup:run fora do request-lifecycle.
            RunBackupJob::dispatch(auth()->id());

            $output = ['success' => 1,
                'msg' => __('lang_v1.backup_enfileirado'),
            ];
        } catch (\Throwable $e) {
            // O legado usava `catch (Exception $e)` sem barra dentro do namespace
            // App\Http\Controllers: a classe não existe, o catch nunca casava e
            // qualquer falha do backup:run virava 500 em vez de banner.
            report($e);

            $output = ['success' => 0,
                'msg' => $e->getMessage(),
            ];
        }

        return back()->with('status', $output);
    }

    /**
     * Downloads a backup zip file.
     *
     * TODO: make it work no matter the flysystem driver (S3 Bucket, etc).
     */
    public function download($file_name)
    {
        if (! auth()->user()->can('backup')) {
            abort(403, 'Unauthorized action.');
        }

        //Disable in demo
        if (config('app.env') == 'demo') {
            $output = ['success' => 0,
                'msg' => 'Feature disabled in demo!!',
            ];

            return back()->with('status', $output);
        }

        [$disk, $path] = $this->resolverArquivo($file_name);

        return $disk->download($path, basename($path));
    }

    /**
     * DELETE /backup/{file_name}. Nunca por GET: um link externo apagaria backup.
     */
    public function delete($file_name)
    {
        if (! auth()->user()->can('backup')) {
            abort(403, 'Unauthorized action.');
        }

        //Disable in demo
        if (config('app.env') == 'demo') {
            $output = ['success' => 0,
                'msg' => 'Feature disabled in demo!!',
            ];

            return back()->with('status', $output);
        }

        // Valida o nome ANTES de qualquer outra coisa: nome suspeito e sempre 404,
        // independente de quantos backups existam no disco.
        [$disk, $path] = $this->resolverArquivo($file_name);

        // Contar e apagar num passo só: sem a trava, duas abas veem "restam 2" e apagam os 2.
        $trava = Cache::lock('backup:excluir', 60);
        if (! $trava->get()) {
            return back()->with('status', [
                'success' => 0,
                'msg' => __('lang_v1.backup_exclusao_em_andamento'),
            ]);
        }

        try {
            // Nunca deixar o disco sem nenhum backup.
            if (count($this->arquivosZip()) <= 1) {
                return back()->with('status', [
                    'success' => 0,
                    'msg' => __('lang_v1.backup_ultimo_nao_excluir'),
                ]);
            }

            $disk->delete($path);
        } finally {
            $trava->release();
        }

        return back()->with('status', [
            'success' => 1,
            'msg' => __('lang_v1.success'),
        ]);
    }

    /**
     * Lista os .zip da pasta de backup no disco configurado.
     *
     * @return array<int, string>
     */
    private function arquivosZip()
    {
        $disk = Storage::disk(config('backup.backup.destination.disks')[0]);
        $pasta = str_replace('\\', '/', (string) config('backup.backup.name'));

        return array_values(array_filter(
            $disk->files($pasta),
            function ($f) {
                return substr($f, -4) === '.zip';
            }
        ));
    }

    /**
     * Valida o nome do arquivo e devolve [disk, caminho]. 404 em qualquer suspeita.
     *
     * O legado concatenava `config('backup.backup.name').'/'.$file_name` sem
     * validar: como o disco é `public/uploads`, um `..` alcançava (e o delete
     * APAGAVA) arquivo de qualquer outro tenant.
     *
     * @param  string  $file_name
     * @return array{0: \Illuminate\Contracts\Filesystem\Filesystem, 1: string}
     */
    private function resolverArquivo($file_name)
    {
        abort_unless(preg_match(self::NOME_VALIDO, (string) $file_name) === 1, 404, "The backup file doesn't exist.");
        abort_if(str_contains($file_name, '..'), 404, "The backup file doesn't exist.");

        $pasta = str_replace('\\', '/', (string) config('backup.backup.name'));
        $disk = Storage::disk(config('backup.backup.destination.disks')[0]);
        $path = $pasta.'/'.$file_name;

        // Cinto e suspensório: o arquivo tem que estar na listagem real da pasta.
        $naPasta = in_array($file_name, array_map('basename', $this->arquivosZip()), true);

        abort_unless($naPasta && $disk->exists($path), 404, "The backup file doesn't exist.");

        return [$disk, $path];
    }
}
