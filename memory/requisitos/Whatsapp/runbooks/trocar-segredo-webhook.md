---
id: requisitos-whatsapp-runbooks-trocar-segredo-webhook
---

# Runbook — Trocar o segredo do webhook do WhatsApp

> US-WA-338. Comando: `whatsapp:whatsmeow-segredo-webhook`, no Hostinger (é onde o app roda; ele chama o daemon no CT 100).
> **Executar em produção só com o sim do [W].** Nenhum passo pede, mostra ou grava segredo à mão.

## Como o daemon se identifica

Cada canal tem uma chave própria. O daemon assina com ela o corpo de cada entrega (`x-hmac-signature`) e o app confere.
Antes disso, um segredo único ia na URL (`?wh=`) e aparecia em log de servidor.

Conferido no fonte da v1.1.3 (`helpers.go`, `media_delivery.go`, `user_cache.go`), a build fixada em produção:

- a assinatura usa a chave do **usuário** do daemon (`POST /session/hmac/config`); `WUZAPI_GLOBAL_HMAC_KEY` só vale para o webhook global, que não usamos;
- o que é assinado é o corpo enviado, tanto em texto quanto em mídia;
- a chave vale na entrega seguinte, sem reconectar nem parear de novo, e sobrevive a reinício;
- a chave fica cifrada no banco do daemon com `WUZAPI_GLOBAL_ENCRYPTION_KEY`, que precisa ser fixa (medido em 2026-12-31: definida, 32 caracteres);
- essa build já não grava a URL nas falhas de entrega: 47 falhas no log e nenhuma com `wh=`. O log anterior a 30/12 gravava, então o segredo atual conta como exposto.

## Primeira troca (tira o segredo da URL)

```bash
php artisan whatsapp:whatsmeow-segredo-webhook             # só mostra o que faria
php artisan whatsapp:whatsmeow-segredo-webhook --aplicar   # grava a chave; a URL ainda não muda
```

A saída esperada é "chave gravada; rode de novo depois da próxima mensagem". Mande uma mensagem de outro celular
para um dos canais e rode o mesmo comando outra vez. Agora sai "chave gravada e URL sem segredo".
Se continuar "esperando a primeira entrega assinada" com mensagem chegando, **pare**: o daemon não está assinando, e nada foi
cortado. O canal segue recebendo pela URL antiga.

Uma hora depois:

```bash
php artisan whatsapp:webhook-canary                        # tem de dar 200, já assinado
php artisan whatsapp:whatsmeow-segredo-webhook             # simulação
```

Quando o comando disser que `WHATSMEOW_WEBHOOK_URL_SECRET` já pode sair do `.env`, tire e rode `php artisan config:cache`.

## Trocas seguintes

O mesmo comando com `--aplicar`, uma vez. A chave anterior vale por mais 60 minutos (`--janela`, mínimo 15, que é o
tempo das retentativas do daemon). Rodar de novo dentro da janela não troca outra vez.

## Se algo falhar

| Situação | O que fazer |
|---|---|
| Comando termina com falha em algum canal | Rodar de novo. A chave anterior continua valendo e a execução seguinte termina com a mesma chave nova |
| Mensagens com 401 depois de restaurar o banco do daemon ou de mudar `WUZAPI_GLOBAL_ENCRYPTION_KEY` | `--reconfirmar --aplicar`: regrava a chave atual no daemon, sem criar outra |
| Canário vermelho logo após a troca | Conferir antes se o site está em deploy (rota vizinha). Não parar o daemon: a fila dele é em memória |
| Canal que estava inativo na troca volta a ser usado | Rodar o comando com `--aplicar` logo depois de reativar: ele não tem chave, e sem o `?wh=` no `.env` as entregas dele dão 401 |
| `APP_KEY` do app trocada | As chaves não abrem mais. Apagar as linhas de `whatsapp_webhook_segredos` pede migration ou comando próprio; falar com o [W] |
