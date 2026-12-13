<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\EmailEAgenda;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\ContaDeEmail;

/**
 * Lê o e-mail e a agenda de um provedor, SÓ COM GET, e só o que mudou desde a última vez
 * (historyId no Gmail, delta no Graph). Nunca envia, nunca cria nem muda nada no provedor.
 *
 * - 401 do provedor: {@see TokenRecusado} (a rodada renova o token uma vez e tenta de novo).
 * - outra falha: exceção comum (a rodada guarda o erro e segue para a próxima conta).
 * - nunca pede o corpo do e-mail: só cabeçalhos (de, assunto), data, conversa e pasta.
 */
interface LeitorDoProvedor
{
    /**
     * @param  array<string, mixed>  $cursores
     * @return array{mensagens: list<array{id: string, conversa: string, direcao: string, remetente: ?string, remetente_nome: ?string, assunto: ?string, data: CarbonImmutable}>, cursores: array<string, mixed>}
     */
    public function lerEmails(ContaDeEmail $conta, string $token, array $cursores, CarbonImmutable $agora): array;

    /**
     * Compromissos da janela (hoje e amanhã no fuso da empresa). `reiniciou` = janela nova: a rodada
     * apaga os da janela velha antes de guardar estes.
     *
     * @param  array<string, mixed>  $cursores
     * @return array{eventos: list<array{id: string, titulo: ?string, inicio: CarbonImmutable, fim: ?CarbonImmutable, dia_inteiro: bool}>, removidos: list<string>, reiniciou: bool, cursores: array<string, mixed>}
     */
    public function lerAgenda(ContaDeEmail $conta, string $token, array $cursores, CarbonImmutable $inicio, CarbonImmutable $fim, string $chaveJanela, string $fuso): array;
}
