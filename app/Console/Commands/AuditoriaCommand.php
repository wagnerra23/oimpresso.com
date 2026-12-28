<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Listeners\AvisaFalhaDaCopia;
use App\Services\Acesso\ArquivoDaAuditoria;
use App\Services\Acesso\SeloDaAuditoria;
use App\Services\Acesso\TestemunhoDoSelo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cuida do registro de auditoria.
 *
 * - `selar`: assina as linhas até ontem. Roda sozinho toda noite.
 * - `conferir`: refaz a conta e diz se algo foi mudado ou apagado. Só lê.
 * - `banco-voltou --motivo="..."`: depois de restaurar uma cópia, ou de perder o arquivo da lista, registra o ocorrido e a conferência volta a valer.
 * - `trancar` / `destrancar`: põe ou tira a trava do banco que recusa mudar e apagar linha.
 * - `arquivar`: passa o que é mais antigo que `acesso.guardar_auditoria_meses` para arquivo e tira do banco.
 */
final class AuditoriaCommand extends Command
{
    protected $signature = 'auditoria {acao : selar | conferir | banco-voltou | trancar | destrancar | arquivar} {--motivo= : Em banco-voltou, o que aconteceu} {--simular : Em arquivar, só conta} {--avisar : Em conferir, avisa a plataforma quando a conta não fecha}';

    protected $description = 'Sela, confere, tranca ou arquiva o registro de auditoria';

    private const TRAVAS = [
        'auditoria_sem_apagar' => "BEFORE DELETE ON activity_log FOR EACH ROW BEGIN IF NOT EXISTS (SELECT 1 FROM acesso_selos s WHERE OLD.id BETWEEN s.de_id AND s.ate_id AND s.arquivado_em IS NOT NULL) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'O registro de auditoria nao se apaga.'; END IF; END",
        'auditoria_sem_mudar' => "BEFORE UPDATE ON activity_log FOR EACH ROW BEGIN IF NOT (OLD.description <=> NEW.description AND (OLD.properties <=> NEW.properties OR NEW.properties = '{\"apagado\":true}') AND OLD.causer_id <=> NEW.causer_id AND OLD.subject_id <=> NEW.subject_id AND OLD.subject_type <=> NEW.subject_type AND OLD.created_at <=> NEW.created_at) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'O registro de auditoria nao se altera.'; END IF; END",
    ];

    public function handle(SeloDaAuditoria $selo, ArquivoDaAuditoria $arquivo): int
    {
        return match ($this->argument('acao')) {
            'selar' => $this->selar($selo),
            'conferir' => $this->conferir($selo),
            'banco-voltou' => $this->bancoVoltou($selo),
            'trancar' => $this->trancar(true),
            'destrancar' => $this->trancar(false),
            'arquivar' => $this->arquivar($arquivo),
            default => $this->naoEntendi(),
        };
    }

    private function selar(SeloDaAuditoria $selo): int
    {
        $s = $selo->selar();
        $this->line($s === null ? 'Nada novo para selar.' : 'Selado: '.$s);

        return self::SUCCESS;
    }

    private function conferir(SeloDaAuditoria $selo): int
    {
        $r = $selo->conferir();
        foreach ($r['problemas'] as $p) {
            $this->error("Trecho de {$p['de']} a {$p['ate']}, selado em {$p['quando']}: tinha {$p['linhas']} linhas, tem {$p['achadas']}, e a conta não fecha.".($p['achadas'] === 0 ? ' Se ele já foi arquivado, o arquivo não está em storage/app/auditoria; se não foi, o trecho saiu do banco.' : ''));
        }
        foreach ($r['voltas'] as $v) {
            $this->line("Volta registrada em {$v['quando']}: {$v['motivo']}");
        }
        if ($r['lista'] !== null) {
            $this->error($r['lista'].' Se o banco ou o disco foi restaurado, registre: php artisan auditoria banco-voltou --motivo="o que aconteceu".');
        }
        if (! $r['ok'] && $this->option('avisar')) {
            Log::critical('Auditoria: a conta de um trecho selado não fecha', ['trechos' => $r['problemas'], 'lista' => $r['lista']]);
            AvisaFalhaDaCopia::avisar('A conferência da auditoria achou trecho que não fecha. Rode auditoria conferir no servidor.');
        }
        $this->line($r['ok'] ? "Auditoria íntegra em {$r['trechos']} trechos, {$r['testemunhados']} conferidos também com a lista fora do banco." : 'Auditoria alterada.');

        return $r['ok'] ? self::SUCCESS : self::FAILURE;
    }

    private function bancoVoltou(SeloDaAuditoria $selo): int
    {
        $motivo = trim((string) $this->option('motivo'));
        if (mb_strlen($motivo) < 10) {
            $this->error('Escreva em --motivo o que aconteceu: a volta fica registrada na lista.');

            return self::INVALID;
        }
        $ultimo = TestemunhoDoSelo::voltou($motivo);
        Log::warning('Auditoria: volta do banco registrada', ['ate_o_selo' => $ultimo, 'motivo' => $motivo]);
        $this->line("Registrado. A lista segue o banco a partir do selo {$ultimo}.");

        return $this->conferir($selo);
    }

    private function trancar(bool $por): int
    {
        try {
            foreach (self::TRAVAS as $nome => $corpo) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$nome}");
                if ($por) {
                    DB::unprepared("CREATE TRIGGER {$nome} {$corpo}");
                }
            }
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);
            $this->error('O banco não deixou criar a trava: falta a permissão TRIGGER para este usuário. O selo diário continua valendo.');

            return self::FAILURE;
        }
        $this->line($por ? 'Trava ligada: o banco recusa mudar e apagar.' : 'Trava desligada.');

        return self::SUCCESS;
    }

    private function arquivar(ArquivoDaAuditoria $arquivo): int
    {
        $r = $arquivo->arquivar((bool) $this->option('simular'));
        $this->line($r === null ? 'Sem prazo definido em ACESSO_GUARDAR_AUDITORIA_MESES: nada sai do banco.' : "Trechos: {$r['trechos']} · linhas: {$r['linhas']}");

        return self::SUCCESS;
    }

    private function naoEntendi(): int
    {
        $this->error('Use: selar, conferir, banco-voltou, trancar, destrancar ou arquivar.');

        return self::INVALID;
    }
}
