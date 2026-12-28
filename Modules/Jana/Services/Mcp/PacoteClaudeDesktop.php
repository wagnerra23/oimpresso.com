<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Mcp;

/**
 * O arquivo que instala a conexão do oimpresso no Claude Desktop (.dxt), com a chave já dentro.
 *
 * Veio de `TeamController::gerarDxt` sem mudar o conteúdo, para a tela do cliente usar o mesmo
 * arquivo que a equipe usa. Quem chama emite a chave (`McpToken::gerar`) e entrega uma vez só.
 *
 * SECURITY: o conteúdo carrega a chave em claro. Nunca gravar, logar nem guardar em cache.
 * Spec: https://github.com/anthropics/dxt
 */
final class PacoteClaudeDesktop
{
    /** Devolve os bytes do arquivo .dxt. */
    public function montar(string $nome, string $titulo, string $descricao, string $raw): string
    {
        // DXT spec atual NÃO suporta server.type=http — apenas {python, node, binary}.
        // Pra MCP HTTP remoto, empacotamos como type=node com mcp-remote como bridge stdio↔HTTP.
        // Requisito no host: Node.js + npx (Claude Desktop tipicamente já tem).
        $manifest = [
            'dxt_version'  => '0.1',
            'name'         => $nome,
            'display_name' => $titulo,
            'version'      => '1.0.0',
            'description'  => $descricao,
            'author' => [
                'name'  => 'Oimpresso ERP',
                'email' => 'wagner@oimpresso.com',
                'url'   => 'https://oimpresso.com',
            ],
            'server' => [
                'type'        => 'node',
                'entry_point' => 'server/index.js',
                'mcp_config'  => [
                    'command' => 'node',
                    'args'    => ['${__dirname}/server/index.js'],
                    'env'     => [
                        'MCP_URL'           => 'https://mcp.oimpresso.com/api/mcp',
                        'MCP_AUTHORIZATION' => 'Bearer ' . $raw,
                    ],
                ],
            ],
        ];

        // Wrapper Node — spawna `npx mcp-remote` com shell:false em Windows (evita
        // bug do cmd parsing quando Node está em "C:\Program Files\nodejs\" com espaço).
        // Em Windows, command='npx.cmd' (Node spawn resolve .cmd via CreateProcess).
        // Em POSIX, command='npx' direto. shell:false em ambos.
        // Lê URL/token de env vars definidas no manifest.json.
        // Bridge nativo Node 18+ — fetch HTTP direto, sem mcp-remote/npx/cmd.exe.
        // Funciona em Windows/macOS/Linux out-of-box. Tamanho < 4KB.
        // Lê JSON-RPC linha-a-linha do stdin, POST com Bearer pro endpoint, SSE+JSON response.
        // Validado: handshake initialize + tools/list (7 tools) sem deps externas.
        $serverStub = <<<'JS'
#!/usr/bin/env node
// Oimpresso MCP DXT — bridge stdio↔HTTP nativo (Node 18+ fetch).
const fs = require('fs');
const path = require('path');
const os = require('os');

const LOG = path.join(os.tmpdir(), 'oimpresso-mcp-debug.log');
function log(msg) { try { fs.appendFileSync(LOG, `[${new Date().toISOString()}] ${msg}\n`); } catch {} }

const url  = process.env.MCP_URL;
const auth = process.env.MCP_AUTHORIZATION;

log('========== START ==========');
log(`platform=${process.platform} node=${process.version}`);
log(`url=${url || '<MISSING>'} auth=${auth ? '<SET>' : '<MISSING>'}`);

if (!url || !auth) { log('FATAL env'); process.exit(1); }
if (typeof fetch !== 'function') { log('FATAL: fetch ausente — Node < 18'); process.exit(1); }

let sessionId = null;
let buffer = '';

async function postOne(line) {
  const headers = {
    'Content-Type': 'application/json',
    'Accept': 'application/json, text/event-stream',
    'Authorization': auth,
  };
  if (sessionId) headers['Mcp-Session-Id'] = sessionId;

  let res;
  try {
    res = await fetch(url, { method: 'POST', headers, body: line });
  } catch (e) {
    log(`fetch error: ${e.message}`);
    try {
      const msg = JSON.parse(line);
      if (msg.id !== undefined) {
        process.stdout.write(JSON.stringify({
          jsonrpc: '2.0', id: msg.id,
          error: { code: -32603, message: 'Bridge fetch error: ' + e.message },
        }) + '\n');
      }
    } catch {}
    return;
  }

  const newSession = res.headers.get('mcp-session-id');
  if (newSession && newSession !== sessionId) {
    sessionId = newSession;
    log(`session=${sessionId}`);
  }

  if (res.status === 202 || res.status === 204) { log(`-> ${res.status} (no body)`); return; }

  const ct = (res.headers.get('content-type') || '').toLowerCase();

  if (ct.includes('text/event-stream') && res.body) {
    const reader = res.body.getReader();
    const decoder = new TextDecoder('utf-8');
    let sseBuf = '';
    try {
      while (true) {
        const { value, done } = await reader.read();
        if (done) break;
        sseBuf += decoder.decode(value, { stream: true });
        let evEnd;
        while ((evEnd = sseBuf.indexOf('\n\n')) >= 0) {
          const ev = sseBuf.slice(0, evEnd);
          sseBuf = sseBuf.slice(evEnd + 2);
          for (const evLine of ev.split('\n')) {
            if (evLine.startsWith('data:')) {
              const data = evLine.slice(5).trim();
              if (data) process.stdout.write(data + '\n');
            }
          }
        }
      }
    } catch (e) { log(`SSE read error: ${e.message}`); }
  } else {
    const text = await res.text();
    if (text) process.stdout.write(text.endsWith('\n') ? text : text + '\n');
  }
}

process.stdin.setEncoding('utf-8');
process.stdin.on('data', (chunk) => {
  buffer += chunk;
  let nl;
  while ((nl = buffer.indexOf('\n')) >= 0) {
    const line = buffer.slice(0, nl).replace(/\r$/, '').trim();
    buffer = buffer.slice(nl + 1);
    if (!line) continue;
    postOne(line).catch((e) => log(`postOne uncaught: ${e.message}`));
  }
});

process.stdin.on('end', () => { log('stdin ended'); process.exit(0); });
process.stdin.on('error', (e) => { log(`stdin error: ${e.message}`); process.exit(1); });

log('bridge listening');
JS;

        // Empacota ZIP (.dxt) em arquivo temporário
        $tmpFile = tempnam(sys_get_temp_dir(), 'dxt_');
        $zip = new \ZipArchive();
        $zip->open($tmpFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString(
            'manifest.json',
            json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
        $zip->addFromString('server/index.js', $serverStub);
        $zip->close();

        $contents = file_get_contents($tmpFile);
        @unlink($tmpFile);

        return (string) $contents;
    }
}
