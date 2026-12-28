<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT', '/auth/google/callback'),
        // Onda C (motor): retorno do OAuth de leitura do Gmail e da Google Agenda do dono.
        // Vazio = <APP_URL>/forja/motor/email-agenda/google/retorno.
        'email_redirect' => env('GOOGLE_EMAIL_REDIRECT'),
    ],

    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        'redirect' => env('MICROSOFT_REDIRECT', '/auth/microsoft/callback'),
        'tenant' => env('MICROSOFT_TENANT_ID', 'common'),
        // Onda C (motor): retorno do OAuth de leitura do Outlook e do calendário do dono.
        // Vazio = <APP_URL>/forja/motor/email-agenda/microsoft/retorno.
        'email_redirect' => env('MICROSOFT_EMAIL_REDIRECT'),
    ],

    /*
    |--------------------------------------------------------------------------
    | OpenAI — Daily Brief (ADR 0091) + hybrid embedder Meilisearch (ADR 0036)
    |--------------------------------------------------------------------------
    |
    | Chave global única OPENAI_API_KEY. Vive em config/ raiz pra sobreviver a
    | `config:cache` — env() fora de config/ retorna null quando cacheado, então
    | services que precisam da chave devem ler via config('services.openai.api_key'),
    | nunca env() direto (larastan barra; quebra silenciosamente em prod cacheado).
    */
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
    ],

    // Jana: aviso de IA fora ao dono da conta da OpenAI (Modules/Jana/Services/IaFora).
    // Vazio = primeiro usuário de ADMINISTRATOR_USERNAMES. Regras fixas em copiloto.ia_fora.
    'jana_ia_fora' => [
        'ligado' => env('JANA_IA_FORA_LIGADO', true),
        'avisar_user_id' => env('JANA_IA_FORA_AVISAR_USER_ID'),
        'avisar_business_id' => env('JANA_IA_FORA_AVISAR_BUSINESS_ID'),
        'avisar_email' => env('JANA_IA_FORA_AVISAR_EMAIL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | GitHub API — PAT pra GitMainResolver (drift/stale guard handoff, ADR 0283)
    |--------------------------------------------------------------------------
    |
    | Mesmo PAT scope `repo` de PublicarSkillNoGitService (ADR 0076). Vive em
    | config/ raiz pra sobreviver a `config:cache` (igual openai acima); services
    | leem via config('services.github.*'), nunca env() direto (larastan barra).
    | Sem o token, GitMainResolver degrada: stale_warning = null (sem warning falso).
    */
    'github' => [
        'token' => env('GITHUB_API_TOKEN'),
        'repo'  => env('COPILOTO_PUBLISH_REPO', 'wagnerra23/oimpresso.com'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Asaas — flags de segurança financeira
    |--------------------------------------------------------------------------
    |
    | Credenciais Asaas (api_key, ambiente) vivem em `payment_gateway_credentials`
    | criptografadas por tenant — NÃO ficam aqui.
    |
    | Aqui só vive a flag global pra refund (estorno de cobrança JÁ PAGA).
    | Default FALSE — em prod o estorno mexe com dinheiro real do pagador
    | e exige aprovação humana. Ativado apenas após validação em homologação
    | (US futura com botão admin + auditoria).
    |
    | Quando false, RefundCobrancaAsaasJob:
    |   - NÃO chama POST /api/v3/payments/{id}/refund
    |   - Loga "TODO ativar ASAAS_REFUND_ENABLED" + retorna
    |   - Garante que ambiente prod fica seguro até Wagner liberar
    */
    'asaas' => [
        'refund_enabled' => (bool) env('ASAAS_REFUND_ENABLED', false),
    ],

    /*
     * Loja Nuvemshop — Modules/Marketplaces (ADR 0443). DESLIGADA: `ativo` é a flag que liga a integração inteira, e só o
     * [W] liga, depois de criar o app de parceiro em partners.nuvemshop.com.br. app_id e
     * client_secret vêm do ambiente (Vaultwarden → .env), nunca do git. O client_secret também é a
     * chave do HMAC que assina os webhooks da Nuvemshop. `user_agent` é exigido em toda chamada
     * à API (sem ele a Nuvemshop devolve 400): o NuvemshopOAuth o envia na troca do código, e todo
     * cliente HTTP novo da Nuvemshop (fatia c: pedidos, produtos) deve enviar o mesmo cabeçalho.
     */
    'nuvemshop' => [
        'ativo' => (bool) env('MARKETPLACES_NUVEMSHOP_ATIVO', false),
        'app_id' => env('NUVEMSHOP_APP_ID', ''),
        'client_secret' => env('NUVEMSHOP_CLIENT_SECRET', ''),
        'authorize_url' => env('NUVEMSHOP_AUTHORIZE_URL', 'https://www.nuvemshop.com.br/apps/{app_id}/authorize'),
        'token_url' => env('NUVEMSHOP_TOKEN_URL', 'https://www.nuvemshop.com.br/apps/authorize/token'),
        'user_agent' => env('NUVEMSHOP_USER_AGENT', 'oimpresso ERP (suporte@oimpresso.com)'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Inter PJ — shared infra Banking API + PIX (US-RB-045..047, US-RB-050..051)
    |--------------------------------------------------------------------------
    |
    | ⚠️ Multi-tenant Tier 0 IRREVOGÁVEL (ADR 0093): credenciais por tenant
    | (client_id/client_secret/cert paths/secret_webhook/chave_pix) ficam em
    | `payment_gateway_credentials.config_json` (cifrado; até 2026-11-24 em
    | `rb_boleto_credentials`). NÃO use estas envs
    | pra credencial real de produção.
    |
    | As envs aqui só atendem (a) sandbox local de dev (Wagner cobrança
    | imediata smoke), (b) ambientes onde só existe 1 tenant (single-instance
    | self-host), e (c) defaults compartilhados (api_base_url, webhook_hmac
    | de validação assinatura quando o tenant não cadastrou o seu).
    |
    | InterPixCobrancaService (US-RB-050) e InterWebhookController (US-RB-051)
    | priorizam SEMPRE o config_json da credencial do tenant; estes valores
    | são fallback dev-only.
    */
    'inter' => [
        'client_id' => env('INTER_CLIENT_ID'),
        'client_secret' => env('INTER_CLIENT_SECRET'),
        'certificate_path' => env('INTER_CERT_PATH'),
        'private_key_path' => env('INTER_KEY_PATH'),
        'api_base_url' => env('INTER_API_BASE', 'https://cdpj.partners.bancointer.com.br'),
        'webhook_hmac' => env('INTER_WEBHOOK_HMAC'),
        'pix_chave' => env('INTER_PIX_CHAVE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Slack — webhooks de alerta operacional (gap Onda 6 Sells smoke)
    |--------------------------------------------------------------------------
    |
    | Incoming Webhook URL pra notificar time MCP quando smoke automatizado
    | detecta drift. NÃO usar pra credencial Slack OAuth (App-level token);
    | aqui é simples HTTP POST sem auth — Slack valida via URL secreta.
    |
    | Default null = notificação Slack desabilitada (smoke ainda loga ALERT
    | em Log::channel('single')->error). Ativar em prod via .env Hostinger:
    |
    |     SLACK_SMOKE_WEBHOOK_URL=https://hooks.slack.com/services/T.../B.../...
    |
    | Compatível com Mattermost e Discord (formato Slack-compatible block kit).
    | Comando caller: app/Console/Commands/Sells/SmokeDailyCommand.php
    */
    'slack' => [
        'smoke_webhook_url' => env('SLACK_SMOKE_WEBHOOK_URL'),
    ],

    /*
    | Consent banner LGPD (ADR 0191) — pré-req Microsoft Clarity / GA4 / Pixel.
    | Versionar `cookie_name` (_v1 → _v2) força reapresentação do banner.
    */
    'consent' => [
        'cookie_name'     => 'oimpresso_consent_v1',
        'cookie_ttl_days' => (int) env('CONSENT_COOKIE_TTL_DAYS', 365),
        'categories'      => ['necessary', 'analytics', 'marketing'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Microsoft Clarity (session replay + heatmaps) — ADR 0191 LGPD-compliant
    |--------------------------------------------------------------------------
    |
    | Setup: criar projeto em https://clarity.microsoft.com → anotar PROJECT_ID
    | Ativação: CLARITY_ENABLED=true + CLARITY_PROJECT_ID=xxx em .env produção
    | Default OFF — sem ativação manual Wagner, snippet NÃO carrega em lugar
    | nenhum (zero risco de tracking sem opt-in).
    |
    | Multi-tenant: 1 projeto Clarity global + custom tag `business_id` no JS
    | (filtragem nativa no dashboard). NUNCA criar 1 projeto por business.
    |
    | mask_strategy:
    |   - 'mask-all' (default LGPD-safe) → mascarariza TODO texto/input;
    |     unmask seletivo via `data-clarity-unmask="True"` em elementos seguros.
    |   - 'mask-none' → captura tudo (NÃO usar em prod com PII de cliente).
    */
    'clarity' => [
        'enabled'       => (bool) env('CLARITY_ENABLED', false),
        'project_id'    => env('CLARITY_PROJECT_ID'),
        'mask_strategy' => env('CLARITY_MASK_STRATEGY', 'mask-all'),
    ],

    // Chave pública da base de processos do CNJ (DataJud). Sem ela, a busca no tribunal não consulta nada.
    'datajud' => ['chave' => env('DATAJUD_CHAVE')],
];
