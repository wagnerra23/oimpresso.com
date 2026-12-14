<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

/**
 * Ação que manda mensagem a quem NÃO é cliente final: fornecedor, funcionário ou parceiro (onda B
 * e onda D). O recado pedido pelo dono na conversa ({@see MensagemAPessoaAcao}) e os recados que
 * nascem de uma fonte do motor ({@see RecadoDoGerente}: prorrogação ao fornecedor no furo de caixa,
 * aviso ao contador do certificado e da nota rejeitada).
 *
 * O que o motor faz com toda ação desta família (ExecutorDeAcoes, DecisaoDoDono, a tela):
 * - o cartão mostra para quem, o canal e o texto EXATO; aprovar vale só para o texto visto (hash);
 * - aprovada, espera a janela de desfazer; depois o executor confere o texto aprovado, a chave do
 *   TIPO da pessoa (`ChaveDeEnvio::estadoParaPessoa`, separada da do cliente) e o horário comercial;
 * - nunca entra no "faz e me avisa": cada texto é único e só sai com o recibo do que o dono viu;
 * - `chegaAoCliente()` = false: não conta no limite de 1 mensagem por cliente a cada 48 h.
 *
 * `preparado.destinatario` traz `tipo` (fornecedor | funcionario | parceiro) e `pessoa_id`.
 */
interface AcaoAPessoa extends AcaoExecutavel {}
