window.JANA_TELA_UNICA_HTML = `<title>Jana tela única</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="claude:search" content="Protótipo da tela única da Jana no ERP oimpresso: a conversa fica sempre no centro e tarefas, arquivos prontos, metas e ajustes abrem ao lado, sem sair dela. A Jana abre com uma mensagem curta e traz uma decisão por vez, como mensagem, com Sim, Editar e Depois. Avisa na conversa quando termina uma tarefa. Dá para aprovar, editar, adiar, desfazer, orientar uma tarefa e abrir arquivos de exemplo. Tem conversas por assunto, com memória própria, e aceita voz. Também pode ser procurada como Gerente, Decisões do dia ou assistente do dono.">
<meta name="claude:viewport-fit-sides" content="cover">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&display=swap">
<style>
/* VOICE work
   IDEA a conversa nunca sai do lugar; tudo o mais abre ao lado (estrutura do Claude Duet)
   PICTURE uma pessoa do trabalho que escreve pouco: uma mensagem, uma decisão, a próxima
   COLOUR tokens do Design System oimpresso (roxo 295 só na ação e no estado ativo; sidebar preta fixa)
   TYPE IBM Plex Sans (DS), números tabulares
   LAYOUT menu | conversas (histórico e assuntos, num ícone da barra de cima, como no ProClaude; [W] 2026-12-14) | conversa no centro | painel ao lado (lista, tarefa, tela ligada), que abre e fecha; no celular o painel cobre a conversa
   LARGURA quem decide é o espaço da própria tela (@container), não a janela: ao lado do menu do sistema sobra menos. Até 679 o painel cobre; de 680 em diante ficam lado a lado; conversa com 740 ou mais põe o caixa ao lado das prioridades ([W] 2026-12-14: "responsividade", "cada pixel é importante"). A divisa entre conversa e painel arrasta e fica guardada ("barra no meio para split ajustável e salvar"); no sistema, guardar por usuário
   Protótipo: pedido [W] 2026-12-14 ("tudo na mesma tela com fácil uso", "quero seguir o Duet da Claude", "o duet é muito mais fácil o uso", "tarefas abre do lado", "sub tarefas, ou telas vinculadas a processos abre do lado", ícones só na tela pequena, voz e conversas por assunto).
   COMO NO DUET ([W] 2026-12-14, "aprovo as seis"): 1) abre com uma mensagem curta, e caixa, agenda, metas e noite só aparecem se a pessoa pedir; 2) a decisão é uma mensagem da Jana, uma por vez, e o que não é para hoje espera convite; 3) Tarefas tem duas listas, Com você e Com a Jana, e o resto fica recolhido; 4) ela volta sozinha à conversa quando termina, com o arquivo; 5) a barra tem Tarefas, Artefatos e Ajustes (o nome era Prontos; [W] 2026-12-16 trocou por Artefatos, porque Arquivos é o nome de um módulo), e Metas abre pela conversa e por Ajustes; 6) no celular, só a conversa, o campo e um ícone. Fica o que o Duet não tem: ver o trabalho acontecendo, desfazer e limites do que ela faz sozinha.
   PLANO ([W] 2026-12-15, "1 sim / 2 por empresa / 3 ok / 4 ok"): a Jana básica vem em todo pacote; o Jana Pro é por empresa e libera escrever e mandar mensagens, trabalhos longos e a equipe usar; franquia de 100 trabalhos longos e 1.000 respostas por mês, com o uso à vista em Ajustes › Plano; o Pro abre ao lado, como os outros painéis. Preço decidido por [W] em 2026-12-15; o valor fica fora do git (Tier 0).
   EQUIPE ([W] 2026-12-21, "faça tudo"; ADR 0506): no Pro, o dono passa uma área para alguém em Ajustes › Quem responde. As tarefas da área saem da fila dele e vão para a Jana dessa pessoa, com aviso no WhatsApp; se ficarem sem resposta até o dia seguinte, voltam para o dono, que também pode pegar qualquer uma em Tarefas › Com a equipe. Pagamento, preço, margem e metas nunca saem do dono. Quem recebe uma área usa a Jana dentro do Pro da empresa (PLANO, 2026-12-15) e vê só as próprias áreas: sem metas, caixa, regras nem conversas do dono. "Ver como a Eliana vê" mostra essa tela no protótipo; no sistema, cada um entra com o próprio login.
   TRABALHO DA EQUIPE ([W] 2026-12-31, "Tarefas é o centro do meu projeto", "a comunicação visual é mais serviço"): Tarefas passa a mostrar também o serviço. Quem faz abre a Jana e vê o trabalho de hoje, um por vez, com Começar, Parar e Terminei; o dono e quem responde pela Produção veem cada pessoa, o que está parado e o que está sem ninguém. Nada é copiado: vem da etapa da OS, da instalação e da tarefa avulsa. Quem faz não vê valor.
   Junta Jana (/ia*) e Gerente (/forja/motor*). Dados de exemplo. Fonte = este arquivo (ADR 0438). */
:root{color-scheme:light dark;
/* Cores = Design System (colors_and_type.css, --color-*), que o shell carrega e que chegam aqui
   por herança. Sem cópia de valor: quando o DS muda, esta tela muda junto ([W] 2026-12-18).
   Os papéis seguem os da tela viva (TelaUnica.tsx): bg-background, bg-card, bg-muted,
   text-muted-foreground, bg-primary, bg-primary/10 no ativo e bg-primary/90 no hover. */
--bg:var(--color-background);
--bg-2:var(--color-muted);
--surface:var(--color-card);
--border:var(--color-border);
--text:var(--color-foreground);
--text-dim:var(--color-muted-foreground);
--accent:var(--color-primary);
--accent-hi:color-mix(in oklab,var(--color-primary) 90%,transparent);
--accent-soft:color-mix(in oklab,var(--color-primary) 12%,transparent);
--accent-fg:var(--color-primary-foreground);
--accent-tx:var(--color-primary);
--pos:var(--color-success-fg);
--neg:var(--color-destructive-fg);
--warn:var(--color-warning-fg);
--sb-bg:oklch(.21 .025 295);--sb-border:oklch(.30 .03 295);--sb-text:oklch(.80 .008 295);--sb-dim:oklch(.66 .01 295);--sb-hi:oklch(.97 .004 295);--sb-active:oklch(.34 .05 295);
--ease:cubic-bezier(.22,1,.36,1);
/* rampa do DS (colors_and_type.css). Papéis: 1 apoio · 2 lista e painel · 3 conversa · 4 título do cartão · 5 abertura */
--fs-3:12.5px;--fs-4:13.5px;--fs-5:15px;--fs-6:18px;--fs-7:22px;
--t1:var(--fs-3);--t2:var(--fs-4);--t3:var(--fs-5);--t4:var(--fs-6);--t5:var(--fs-7)}
:root[data-theme=light]{color-scheme:light}
:root[data-theme=dark]{color-scheme:dark}
*{box-sizing:border-box;min-width:0}
[hidden]{display:none!important}
html,body{height:100%}
body{margin:0;background:var(--bg);color:var(--text);font:var(--t2)/1.5 "IBM Plex Sans",system-ui,sans-serif;font-variant-numeric:tabular-nums;overflow:hidden;-webkit-font-smoothing:antialiased}
button,input,textarea,select{font:inherit;color:inherit}
button{cursor:pointer}
form,h1,h2,h3,p,dl,dd,ul{margin:0;padding:0}
ul{list-style:none}
:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
h2:focus{outline:0}
.dim{color:var(--text-dim)}
.ruim{color:var(--neg)}
small{font-size:var(--t1);color:var(--text-dim)}
.so-leitor{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}

.app{display:grid;grid-template-columns:196px minmax(0,1fr);height:100%}
.sb{background:var(--sb-bg);color:var(--sb-text);overflow-y:auto;padding:12px 8px;padding-left:max(8px,env(safe-area-inset-left,0px));scrollbar-width:none}
.emp{padding:2px 10px 14px;color:var(--sb-hi);font-weight:600}
.emp small{display:block;font-weight:400;color:var(--sb-dim)}
.sb a{display:flex;align-items:center;gap:11px;min-height:34px;padding:4px 10px;border-radius:8px;color:inherit;text-decoration:none}
.sb a.on{background:var(--sb-active);color:var(--sb-hi);font-weight:500}
.sb a svg{width:17px;height:17px;flex:none}
.sb a b{margin-left:auto;background:oklch(.70 .15 295);color:oklch(.14 .02 295);border-radius:99px;min-width:21px;text-align:center;padding:0 6px;font-size:var(--t1);font-weight:600}
.sb hr{border:0;border-top:1px solid var(--sb-border);margin:10px}
.sb .g{color:var(--sb-dim);padding:5px 10px;display:flex;justify-content:space-between}

.main{display:flex;flex-direction:column;height:100%;overflow:hidden;container:jana/inline-size}
.top{display:flex;align-items:center;gap:10px;min-height:46px;padding:0 max(10px,env(safe-area-inset-right,0px)) 0 16px}
/* IA fora: faixa logo abaixo da barra enquanto a IA não responde (abra com ?iafora). */
.fora{display:grid;gap:2px;margin:8px 12px 0;padding:10px 14px;border:1px solid color-mix(in oklch,var(--warn) 40%,transparent);border-radius:8px;background:color-mix(in oklch,var(--warn) 10%,var(--bg));font-size:var(--t2)}
.campo :disabled{opacity:.45;cursor:not-allowed}
.fora strong{font-weight:500}.fora span{color:var(--text-dim)}
.av{width:26px;height:26px;border-radius:8px;background:var(--accent);color:var(--accent-fg);display:grid;place-items:center;font-weight:600;flex:none}
h1{font-size:var(--t3);font-weight:600}
.abre{display:flex;gap:4px;margin-left:auto}
.abre button{display:flex;align-items:center;gap:7px;border:0;background:none;border-radius:8px;min-height:36px;padding:4px 11px;color:var(--text-dim);font-weight:500;white-space:nowrap}
.abre button:hover{background:var(--bg-2);color:var(--text)}
.abre button[aria-expanded=true]{background:var(--accent-soft);color:var(--accent-tx)}
/* com abas abertas, só o ícone ([W] 2026-12-15: "ícones, e as abas no final" · "se tiver espaço deixe os nomes");
   o nome segue no title e no aria-label */
.top:has(.abas:not([hidden])) .abre button{position:relative;width:36px;padding:0;justify-content:center}
.top:has(.abas:not([hidden])) .abre button span{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
.top:has(.abas:not([hidden])) .abre button b{position:absolute;top:0;right:-3px;min-width:16px;line-height:16px;padding:0 4px}
.abre svg{width:17px;height:17px}
.abre b{background:var(--accent);color:var(--accent-fg);border-radius:99px;min-width:19px;text-align:center;padding:0 5px;font-size:var(--t1);font-weight:600;line-height:19px}
.abre #ab-menu,.abre #ab-tela{display:none}
.corpo{flex:1;display:flex;overflow:hidden;position:relative}

.chat{flex:1;display:flex;flex-direction:column;overflow:hidden;container:chat/inline-size}
.thread{flex:1;overflow-y:auto;padding:2px 16px 12px;position:relative;scrollbar-width:thin}
.in{max-width:760px;margin:0 auto;display:flex;flex-direction:column;gap:14px;font-size:var(--t3)}
/* conversas: o histórico e os assuntos, num ícone à esquerda da barra; largo fica ao lado, estreito passa por cima */
.hb{display:flex;gap:2px;margin-left:-8px}
.hb button{display:grid;place-items:center;border:0;background:none;border-radius:8px;width:36px;height:36px;color:var(--text-dim)}
.hb button:hover{background:var(--bg-2);color:var(--text)}
.hb button[aria-expanded=true]{background:var(--accent-soft);color:var(--accent-tx)}
.hb svg{width:18px;height:18px}
.cam{font-weight:500;color:var(--text-dim);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:34ch}
.cam:empty{display:none}.cam::before{content:"/";margin-right:8px;opacity:.6}
.sp{flex:none;width:7px;margin:0 -4px 0 -3px;z-index:3;cursor:col-resize;touch-action:none;background:none}.sp:hover,.sp:focus-visible,.sp.puxa{background:var(--accent-soft);outline:0}
.hs{flex:none;width:var(--lw,248px);border-right:1px solid var(--border);background:var(--surface);display:flex;flex-direction:column;gap:8px;padding:8px;overflow:hidden}
.hs .cp{min-height:34px}
.hl{flex:1;overflow-y:auto;scrollbar-width:thin;display:grid;align-content:start;gap:1px}
/* barra de rolagem fina, sem setas e sem trilho, no vão da borda; discreta parada, mais forte com o mouse nela ([W] 2026-12-30: "melhorar a barra de rolagem"). Fora do Chrome fica a fina do navegador */
@media(hover:hover) and (pointer:fine){@supports selector(::-webkit-scrollbar){.hl,.thread,.fp,.lc{scrollbar-width:auto!important;scrollbar-color:auto!important}
.hl::-webkit-scrollbar,.thread::-webkit-scrollbar,.fp::-webkit-scrollbar,.lc::-webkit-scrollbar{width:8px}.hl::-webkit-scrollbar-button,.thread::-webkit-scrollbar-button,.fp::-webkit-scrollbar-button,.lc::-webkit-scrollbar-button{display:none}.hl::-webkit-scrollbar-track,.thread::-webkit-scrollbar-track,.fp::-webkit-scrollbar-track,.lc::-webkit-scrollbar-track{background:transparent}
.hl::-webkit-scrollbar-thumb,.thread::-webkit-scrollbar-thumb,.fp::-webkit-scrollbar-thumb,.lc::-webkit-scrollbar-thumb{min-height:40px;border:2px solid transparent;border-radius:99px;background:color-mix(in oklab,var(--text-dim) 32%,transparent) content-box}
.hl::-webkit-scrollbar-thumb:hover,.thread::-webkit-scrollbar-thumb:hover,.fp::-webkit-scrollbar-thumb:hover,.lc::-webkit-scrollbar-thumb:hover{background-color:var(--text-dim)}}
.hl{margin-right:-8px;scrollbar-gutter:stable}}
.hl .gh{display:flex;align-items:center;justify-content:space-between;padding:10px 8px 3px;font-size:var(--t1);font-weight:500;color:var(--text-dim)}
.hs .hi{display:flex;align-items:center;gap:8px;width:100%;min-height:32px;padding:4px 8px;border:0;border-radius:8px;background:none;text-align:left}
.hs .hi span{flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.hs .hi:hover{background:var(--bg-2)}
.hs .hi[aria-current]{background:var(--accent-soft);color:var(--accent-tx);font-weight:500}
.hs .hi b{font-size:var(--t1);font-weight:500;color:var(--warn)}
.hs .hi svg{width:17px;height:17px;flex:none}
/* lista por dia: ícone de prioridade, nome e prévia da última mensagem; à direita a setinha das tarefas e o número.
   Negrito = mensagem não lida. Módulo sem movimento vai para Outros módulos */
.hn{display:flex;align-items:center;gap:5px;border-radius:8px;padding:0 8px 0 0}.h1b{font:inherit;color:inherit;border:0;background:none;padding:0;cursor:pointer}
.mi{flex:none;width:16px;height:16px;display:grid;place-items:center;color:var(--text-dim)}.hs .mi svg{width:15px;height:15px}
.bo{flex:none;width:8px;height:8px;border-radius:50%}.bo.nl{background:var(--accent)}.bo.tb{background:var(--pos);animation:pisca 1.2s ease-in-out infinite}@keyframes pisca{50%{opacity:.2}}@media (prefers-reduced-motion:reduce){.bo.tb{animation:none}}.hn:hover{background:var(--bg-2)}.hn[data-on]{background:var(--accent-soft)}
.pi{flex:none;width:16px;height:16px;display:grid;place-items:center}.hs .pi svg{width:15px;height:15px}.pi.u{color:var(--neg)}.pi.h{color:var(--warn)}.hs .hi .pi{flex:none}
.hs .hn .hi{flex:0 1 auto;min-width:0;width:auto;background:none}.hn .sx{margin-right:auto}.hn>.pi{margin-left:auto}
.hs .hi .nm{display:block;flex:0 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:400}.hs .hi .nm.nl{font-weight:600;color:var(--text)}
.hs .hi .pv{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:11.5px;color:var(--text-dim);font-weight:400}
.r2{flex:none;display:flex;align-items:center;gap:1px}.r2 b{min-width:12px;text-align:right;font-size:var(--t1);font-weight:500;color:var(--warn)}
.hs .hi b.nv{color:var(--text-dim)}
.sx{flex:none;width:20px;height:22px;border:0;background:none;padding:0;display:grid;place-items:center;color:var(--text-dim);border-radius:6px}.sx:hover{color:var(--text)}
.sx .seta,.om .seta{width:13px;height:13px;transition:transform .2s var(--ease)}.sx[aria-expanded=true] .seta,.om[aria-expanded=true] .seta{transform:rotate(90deg)}
.hs .hi.fi{padding-left:32px;min-height:28px;gap:5px}.hs .hi.fi>span:first-child{flex:1}
.hs .hi .mi,.hs .hi .pi,.hs .hi .bo,.hs .hi .es{flex:none}
.es{flex:none;width:16px;height:16px;display:grid;place-items:center;color:var(--text-dim)}.es svg{width:15px;height:15px}
/* sete matizes, um por estado, tirados dos tokens para valer no claro e no escuro. Vermelho fica só para urgente (importância); travada é rosa */
.es.nova{color:var(--accent)}.es.esp{color:var(--warn)}.es.trab{color:oklch(from var(--pos) l c 250)}.es.pronta{color:oklch(from var(--pos) l c 195)}.es.adi{color:var(--text-dim)}.es.conc{color:var(--pos)}.es.trav{color:oklch(from var(--neg) l c 340)}
.es.nova path,.es.esp path,.es.trab path{fill:currentColor}.es.trab{animation:pisca 1.2s ease-in-out infinite}@media (prefers-reduced-motion:reduce){.es.trab{animation:none}}
.hs .hi.e-nova .nm{font-weight:600;color:var(--text)}.hs .hi.e-conc .nm,.hs .hi.e-adi .nm{color:var(--text-dim)}.hs .hi.e-conc .mi{opacity:.6}
.pq{display:block;min-width:0}.pq p{margin:0 0 6px}.pq ul{margin:0;padding-left:18px}.pq li{margin:0 0 6px}
.fh{margin:6px 8px 2px;font-size:11.5px;color:var(--text-dim)}.fo .es{flex:none;width:15px}.fo .es svg{color:inherit}.fo span:not(.es){white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.hs .hi.ln{gap:6px}.hs .hi.ln .nm{flex:1 1 0;min-width:0;text-overflow:clip}.hs .hi.ln .nm.dg{-webkit-mask-image:linear-gradient(to right,#000 calc(100% - 28px),transparent);mask-image:linear-gradient(to right,#000 calc(100% - 28px),transparent)}.hs .hi.ln .mi{margin-right:2px}
/* topo da lista numa linha só ([W] 2026-12-30: "tudo em uma linha, procura, filtro e o novo"): o filtro mora dentro da procura e o + reúne os dois "novo" */
.lb{position:relative;flex:none;display:flex;align-items:center;gap:4px}.pb{flex:1;min-width:0;display:flex;align-items:center;gap:6px;height:34px;padding:0 3px 0 9px;border:1px solid var(--border);border-radius:8px}.pb:focus-within{border-color:var(--accent)}.pb>svg{flex:none;width:14px;height:14px;color:var(--text-dim)}
.pb input{flex:1;min-width:0;height:100%;border:0;padding:0;background:none;color:var(--text);font:inherit;font-size:var(--t2);text-overflow:ellipsis}.pb input:focus{outline:0}.pb input::-webkit-search-cancel-button{display:none}#hf{flex:none;display:flex}#hn:empty{display:none}
.fb{height:28px;min-width:28px;display:flex;align-items:center;justify-content:center;gap:6px;border:0;border-radius:8px;background:none;color:var(--text-dim);padding:0 6px;font-size:var(--t1)}.fb svg{flex:none;width:15px;height:15px}.fb:hover,.fb[aria-expanded=true]{background:var(--bg-2);color:var(--text)}.fb.on{background:var(--accent-soft);color:var(--accent)}.lb>.fb{height:34px;min-width:34px}.lb>.fb svg{width:17px;height:17px}
.fp{position:absolute;z-index:5;top:38px;left:0;right:0;max-height:calc(100vh - 124px);overflow-y:auto;scrollbar-width:thin;display:grid;gap:1px;padding:4px;border:1px solid var(--border);border-radius:10px;background:var(--surface);box-shadow:0 8px 24px rgba(0,0,0,.28)}
.fo{display:flex;align-items:center;gap:8px;min-height:30px;padding:0 8px;border:0;border-radius:6px;background:none;color:var(--text);text-align:left}.fo svg{flex:none;width:15px;height:15px;color:var(--text-dim)}.fo span{flex:1}.fo small{color:var(--text-dim)}.fo:hover{background:var(--bg-2)}.fo[aria-checked=true]{background:var(--accent-soft)}.fo[aria-checked=true] svg{color:var(--accent)}
.hs .hi.om{color:var(--text-dim)}.hs .hi.om span{flex:0 1 auto}.hs .hi.om small{flex:1}.omf .hi{padding-left:8px;color:var(--text-dim)}
.mt{display:flex;align-items:baseline;gap:14px}.mt .hora{margin-left:auto}
.lk.de{display:block;font-size:var(--t1)}
.pe.voz{display:block!important;color:var(--accent-tx)}
.hora{text-align:center;font-size:var(--t1);color:var(--text-dim)}
.fl ul{display:grid;gap:4px;margin:8px 0 0}.fl .graf{max-width:420px;margin-top:8px}
.manha{background:var(--bg-2);border-radius:12px;padding:12px 16px;display:grid;gap:8px}
.manha h2{font-size:var(--t5);font-weight:600;letter-spacing:-.02em;line-height:1.2}
.lk{border:0;background:none;color:var(--accent-tx);font-weight:500;padding:0;min-height:24px;font-size:var(--t2)}
.lk:hover{text-decoration:underline;text-underline-offset:3px}
.m{display:flex;gap:10px;align-items:flex-start}
.m>.av{width:24px;height:24px;font-size:var(--t1);border-radius:6px}
.m>div,.m>article{flex:1}
.m:not(.eu)+.m:not(.eu)>.av{visibility:hidden}
.m.eu{justify-content:flex-end}
.m.eu>div{flex:none;max-width:80%;background:var(--accent-soft);border-radius:12px;padding:8px 14px;overflow-wrap:anywhere}
.m .bt{margin-top:8px}
.nota{display:block;width:120px;margin:4px 0 6px}
.feito{display:grid;grid-template-columns:16px minmax(0,max-content) auto;justify-content:start;gap:10px;align-items:center;font-size:var(--t2);color:var(--text-dim)}
.feito+.feito{margin-top:-14px}
.feito.espera{grid-template-columns:minmax(0,max-content) auto}
.feito svg{width:16px;height:16px}
.ok{color:var(--pos)}

/* a decisão é uma mensagem: sem caixa em volta; a única caixa é o texto que vai sair */
.card{display:grid;gap:8px;max-width:620px}
.card.novo{animation:entra .3s var(--ease)}
@keyframes entra{from{opacity:0;transform:translateY(8px)}}
.hj{color:var(--neg);font-weight:500}
.tit{display:flex;gap:18px;justify-content:space-between;align-items:baseline}
.tit h2,.tit b{font-size:var(--t4);font-weight:600;line-height:1.3;letter-spacing:-.01em}
.tit b{white-space:nowrap;flex:none}
.msg{background:var(--bg-2);border-radius:8px;padding:10px 14px}
.quem{display:flex;align-items:center;gap:4px;font-size:var(--t1);color:var(--text-dim)}
.quem select{border:0;background:none;min-height:26px;padding:0;color:var(--text);font-weight:500}
textarea{display:block;width:100%;margin-top:4px;background:var(--surface);border:1px solid var(--border);border-radius:8px;padding:8px 10px;resize:vertical;font-size:16px}
.bt{display:flex;flex-wrap:wrap;gap:8px;align-items:center;font-size:var(--t2)}
.btn{border:1px solid var(--border);background:var(--surface);border-radius:8px;min-height:38px;padding:6px 16px;font-weight:500;transition:background .15s}
.btn:hover{background:var(--bg-2)}
.btn.p{background:var(--accent);border-color:transparent;color:var(--accent-fg);font-weight:600}
.btn.p:hover{background:var(--accent-hi)}
.btn.q{border-color:transparent;background:none;color:var(--text-dim);padding-inline:10px}
.btn.q:hover{background:var(--bg-2);color:var(--text)}
.btn.m1{min-height:30px;padding:3px 12px}
.btn:disabled{opacity:.55;cursor:default}
.pq{display:grid;gap:10px;border-top:1px solid var(--border);padding-top:12px;font-size:var(--t2)}
.fatos{display:flex;flex-wrap:wrap;gap:6px 28px}
.fatos dt{font-size:var(--t1);color:var(--text-dim)}
.fatos dd{font-weight:500}

.comp{padding:4px 16px calc(6px + env(safe-area-inset-bottom,0px));position:relative}
.comp .in{gap:6px}
/* ela terminou algo e a mensagem ficou fora da vista */
.chegou{display:block;margin:0 auto 6px;border-radius:99px;color:var(--accent-tx)}
.campo{display:flex;align-items:center;gap:2px;background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:4px}
.campo:focus-within{border-color:var(--accent)}
.campo input{flex:1;border:0;background:none;padding:6px 8px;min-height:36px;outline:0;font-size:var(--t3)}
.campo button{border:0;background:none;color:var(--text-dim);border-radius:8px;width:36px;height:36px;display:grid;place-items:center;flex:none}
.campo button:hover{background:var(--bg-2);color:var(--text)}
.campo button.ir{background:var(--accent);color:var(--accent-fg)}
.campo button.ir:hover{background:var(--accent-hi)}
.campo button.on{color:var(--neg)}
.campo svg{width:18px;height:18px}
.campo input{min-width:0;text-overflow:ellipsis}.campo button.dt{width:auto;height:24px;padding:0 8px;margin-right:4px;border:1px solid var(--border);border-radius:6px;font-size:var(--t1)}.campo input:not(:placeholder-shown)~.dt{display:none}.tq{display:none}@media(pointer:coarse),(max-width:600px){.tc{display:none}.tq{display:inline}}
.pe{text-align:center;font-size:var(--t1);color:var(--text-dim)}
.faz{position:absolute;bottom:calc(100% + 4px);left:0;right:0;margin:0 auto;width:min(100% - 32px,760px);background:var(--surface);border:1px solid var(--border);border-radius:12px;box-shadow:0 14px 34px -14px rgb(0 0 0/.45);padding:8px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:2px;z-index:2}
.faz button{display:grid;grid-template-columns:34px minmax(0,1fr);align-items:center;text-align:left;border:0;background:none;border-radius:8px;padding:9px 10px;line-height:1.35}
.faz button:hover{background:var(--bg-2)}
.faz svg{width:20px;height:20px;color:var(--accent-tx);grid-row:1/3}
.faz strong{font-weight:500}

.lado{width:clamp(300px,32%,500px);flex:none;border-left:1px solid var(--border);background:var(--surface);display:flex;flex-direction:column;overflow:hidden}
.lado.larga{width:min(50%,820px,100% - 360px - var(--hs,0px))}
.lado{transition:width .22s var(--ease)}
.corpo.puxa .lado{transition:none}.corpo.puxa{cursor:col-resize;user-select:none}
/* divisa: arrasta para dividir conversa e painel; a medida fica guardada */
.divisa{flex:none;width:13px;margin-inline:-6px;z-index:2;display:grid;place-items:center;cursor:col-resize;touch-action:none;outline:0}
.divisa::before{content:"";width:4px;height:36px;border-radius:4px;background:var(--text-dim);transition:background .15s var(--ease),height .15s var(--ease)}
.divisa:hover::before,.divisa:focus-visible::before,.corpo.puxa .divisa::before{background:var(--accent);height:64px}
.divisa:has(+.lado[hidden]){display:none}
@container jana (min-width:680px){.corpo.medida .lado{width:clamp(300px,var(--div),calc(100% - 360px - var(--hs,0px)))}}
.lado.novo{animation:lado .24s var(--ease)}
@keyframes lado{from{opacity:0;transform:translateX(18px)}}
.lt{display:flex;align-items:center;gap:6px;min-height:46px;padding:0 8px 0 16px}
.lt h2{flex:1;font-size:var(--t3);font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.lt button{border:0;background:none;border-radius:8px;width:36px;height:36px;display:grid;place-items:center;color:var(--text-dim);flex:none}
.lt .volta-conv{width:auto;display:block;white-space:nowrap}
.lt button:hover{background:var(--bg-2);color:var(--text)}
.lt button:first-child{margin-left:-10px}
.lt svg{width:18px;height:18px}
/* abas do que está aberto ao lado (até 3, como no Claude); no celular viram um menu */
.abas{display:flex;gap:2px;flex:1;min-width:0;align-self:stretch;align-items:flex-end;overflow:hidden}
.so-leitor{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.aba{display:flex;align-items:center;min-width:0;max-width:33%;border-radius:8px 8px 0 0}
.lt .aba>button{margin:0;width:auto;height:auto;display:block;border-radius:0}
.lt .aba>button+button{width:28px;display:grid}
.aba>button{border:0;background:none;color:var(--text-dim);font:inherit;font-size:var(--t1);padding:8px 4px 8px 10px;min-height:36px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;cursor:pointer}
.aba>button+button{padding:0;width:28px;flex:none;display:grid;place-items:center}
.aba>button+button svg{width:14px;height:14px}
.aba.on{background:var(--bg-2);box-shadow:inset 0 -2px 0 var(--accent)}.aba.on>button:first-child{color:var(--text);font-weight:600}
.aba>button:hover{color:var(--text)}
.abas-m{display:none;flex:1;min-width:0}
/* as abas sobem para a barra de cima ([W] 2026-12-15: "venda, produção ou compra vão precisar de cada milímetro"):
   o painel que mostra um registro fica sem linha de título; no celular a linha volta, com o seletor */
.top .abas{flex:0 1 auto;max-width:46%;margin-left:6px;padding-left:6px;border-left:1px solid var(--border)}
.top .abas[hidden]{display:none}
/* [W] 2026-12-18 (nota 85): tocar na aba aberta não esconde mais o painel; esconder é este botão, sempre à vista */
.top .esconde{flex:none;align-self:center;width:36px;height:36px;margin-left:2px;border:0;border-radius:8px;background:none;color:var(--text-dim);display:grid;place-items:center;cursor:pointer}
.lc:focus{outline:0}
.top .esconde:hover{background:var(--bg-2);color:var(--text)}.top .esconde svg{width:18px;height:18px}
.top .aba{flex:1 1 0;max-width:170px;min-width:72px}
.so-leitor+.lt.reg+.lc{padding-top:12px}.top .aba>button{min-height:44px}.top .aba>button+button{width:28px;min-height:44px}
.lt.reg{display:none}
.lc{flex:1;overflow-y:auto;padding:0 16px calc(16px + env(safe-area-inset-bottom,0px));scrollbar-width:thin;display:grid;gap:10px;align-content:start}
.lado .campo{background:none;border-radius:8px;padding:2px}
.lado .campo input{font-size:var(--t2)}
.gp{display:flex;align-items:center;gap:8px;min-height:30px;font-weight:600}
.gp span{font-weight:400;color:var(--text-dim)}
.gp .lk{margin-left:auto}
.t{display:grid;grid-template-columns:18px minmax(0,1fr) auto;gap:0 11px;width:calc(100% + 20px);margin:0 -10px;text-align:left;border:0;background:none;border-radius:8px;padding:6px 10px;line-height:1.4}
.t:hover{background:var(--bg-2)}
.t[aria-current=true]{background:var(--accent-soft)}
.t .an{width:18px;height:18px;margin-top:1px}
.t strong{font-weight:500}
.t small{grid-column:2/-1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.t small b{font-weight:500}
.w{color:var(--warn)}.f{color:var(--pos)}.a{color:var(--accent-tx)}
.arq{display:flex;flex-direction:column;justify-content:flex-start;align-items:stretch;border:1px solid var(--border);background:var(--surface);border-radius:8px;padding:0;text-align:left;overflow:hidden;line-height:1.4;width:100%}
.arq:hover{border-color:var(--accent)}
.arq svg{display:block;width:100%;height:auto}
.arq span{display:block;padding:9px 12px 10px}
.arq strong{display:block;font-weight:500}
.arq small{display:block}
.arqs{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.m .arq{flex-direction:row;align-items:center;margin-top:8px;max-width:360px;font-size:var(--t2)}
.m .arq svg{width:84px;flex:none}
.sub{margin:2px 0 6px 29px;width:150px}
.sub span{display:none}
.bar{height:5px;border-radius:99px;background:var(--border);overflow:hidden}
.bar i{display:block;height:100%;background:var(--accent);border-radius:99px}
.row{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:9px 0;border-top:1px solid var(--border);min-height:42px}
.row>span:first-child{flex:1}
.row small{display:block}
.row strong{font-weight:500}
.row.cl{flex-direction:column;align-items:stretch;gap:7px}
/* tarefa urgente: a barra vermelha vem antes do texto */
.card.urg{border-left:3px solid var(--neg);padding-left:12px}
/* aviso só para saber: sem anel, porque não há nada para marcar */
.t.so{grid-template-columns:minmax(0,1fr) auto}.t.so small{grid-column:1/-1}
.row.cl>span:first-child{flex:none}
.row select,.cp{background:var(--surface);border:1px solid var(--border);border-radius:8px;min-height:34px;padding:4px 9px;max-width:176px}
.cp{width:100%;max-width:none}
.cp:focus{outline:0;border-color:var(--accent)}
.gx{display:flex;gap:8px}.gx .btn{flex:none}
.gx .c2{width:96px;flex:none}
.sw{appearance:none;width:36px;height:21px;border-radius:99px;background:var(--border);position:relative;flex:none;margin:0;cursor:pointer;transition:background .18s}
.sw::after{content:"";position:absolute;inset:3px auto 3px 3px;width:15px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgb(0 0 0/.3);transition:transform .18s var(--ease)}
.sw:checked{background:var(--accent)}
.sw:checked::after{transform:translateX(15px)}
.ck{width:20px;height:20px;accent-color:var(--accent);flex:none}
details summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:10px;min-height:46px;border-top:1px solid var(--border)}
details summary::-webkit-details-marker{display:none}
details summary>span{flex:1}
details summary strong{display:block;font-weight:600}
details .seta{width:17px;height:17px;color:var(--text-dim);transition:transform .2s var(--ease)}
details[open]>summary .seta{transform:rotate(90deg)}
.dentro{padding:0 0 12px}
.mais summary{min-height:34px;border:0;color:var(--text-dim);font-weight:500}
.tags{display:flex;flex-wrap:wrap;gap:6px;padding:4px 0}
.tags button{display:flex;align-items:center;gap:6px;border:1px solid var(--border);background:none;border-radius:99px;min-height:30px;padding:2px 11px}
.tags svg{width:12px;height:12px;color:var(--text-dim)}
.passos{display:grid;gap:6px}
.passos li{display:flex;gap:10px}
.passos li span{width:14px;flex:none;text-align:center;color:var(--pos)}
.passos .agora{font-weight:500}
.passos .agora span{color:var(--accent-tx)}
.jan{border:1px solid var(--border);border-radius:8px;overflow:hidden}
.jb{display:flex;gap:5px;align-items:center;padding:7px 10px;background:var(--bg-2);color:var(--text-dim);font-size:var(--t1)}
.jb i{width:8px;height:8px;border-radius:50%;background:var(--border)}
.jb span{margin-left:8px}
.jl{display:flex;justify-content:space-between;gap:12px;padding:8px 12px;border-top:1px solid var(--border)}
.vivo{background:var(--accent-soft);box-shadow:inset 3px 0 var(--accent)}
.vivo small{color:var(--text)}
.rola{overflow-x:auto}
.vers{margin-top:12px}.vers summary{cursor:pointer;font-weight:600;min-height:30px;display:flex;align-items:center}
.aviso-v{background:var(--bg-2);border-radius:8px;padding:6px 10px}
table{width:100%;border-collapse:collapse}
th,td{text-align:left;padding:8px 10px 8px 0;border-bottom:1px solid var(--border);vertical-align:top}
th{color:var(--text-dim);font-weight:500}
[contenteditable]{background:var(--bg-2);border-radius:4px;outline-offset:-2px}
.graf{display:block;width:100%;height:auto;overflow:visible}
.graf text{fill:var(--text-dim);font-size:var(--t1)}
.graf .f1{fill:var(--text);font-weight:600}
.num3{display:grid;grid-template-columns:repeat(3,auto);justify-content:space-between;gap:10px}
.num3 b{display:block;font-size:var(--t3);font-weight:600;white-space:nowrap}

/* falta espaço no topo: some o estado, depois o nome dos botões (fica no título e para leitor de tela) */

/* [W] 2026-12-18 (nota 85, barra a 1280 px): com abas abertas e pouco espaço, o estado vira só o ponto
   (o texto fica no título e para leitor de tela) e as abas ganham a largura, para o nome não cortar em 12 letras */
@container jana (max-width:1100px){.top:has(#abt:not([hidden])) .abas{max-width:58%}}
/* celular: só a conversa, o campo e um ícone. O resto mora atrás dele */
@container jana (max-width:679px){.hb,.abre button:not(#ab-menu):not(#ab-tela){display:none!important}.abre #ab-tela{display:flex}.abre #ab-menu{display:flex;position:relative}.abre #ab-menu b{position:absolute;top:1px;right:0}}
@container jana (max-width:639px){.abre button{width:44px;min-height:44px;padding:0;justify-content:center}.abre button span{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}.abre svg{width:20px;height:20px}}
.telas{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:10px;margin-top:4px}
.ficha{border:1px solid var(--border);border-radius:8px;overflow:hidden}
.seg-vt{display:inline-flex;justify-self:start;border:1px solid var(--border);border-radius:8px;overflow:hidden}.seg-vt button{min-height:32px;padding:0 12px;background:none;border:0;color:inherit;font:inherit;cursor:pointer}.seg-vt button[aria-pressed=true]{background:var(--border);font-weight:600}
/* a tela do sistema foi feita para a largura do computador: no painel ela e desenhada a 1300px e reduzida para caber (ate 75%); o que ainda passar rola */
.vt-barra{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.vt-barra .amplia{margin-left:auto}
.lado.cheia{position:absolute;inset:0;width:100%!important;border:0;z-index:3}.lado.cheia+.divisa,.corpo:has(.lado.cheia) .divisa{display:none}
.lc:has(iframe.tl){grid-template-rows:auto 1fr;align-content:stretch}.tlw{position:relative;overflow:hidden;min-height:420px;border:1px solid var(--border);border-radius:8px;background:#fff}.tlw iframe{position:absolute;top:0;left:0;width:calc(100% / var(--s,1));height:calc(100% / var(--s,1));transform:scale(var(--s,1));transform-origin:0 0;border:0}
.ficha div{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,3fr);gap:12px;padding:10px 14px}
.ficha div+div{border-top:1px solid var(--border)}
.ficha dt{color:var(--text-dim)}.ficha dd{font-weight:500}
/* o menu deste arquivo aberto sozinho; no sistema quem manda é o menu do sistema */
@media(max-width:1180px){.app{grid-template-columns:58px minmax(0,1fr)}.emp,.sb a span,.sb .g,.sb hr{display:none}.sb a{justify-content:center;position:relative;min-height:44px}.sb a b{position:absolute;top:0;right:0;margin:0}.sb{padding-inline:6px}}
@media(max-width:600px){.abas{display:none}.abas-m{display:block}.lt.reg{display:flex}.app{grid-template-columns:minmax(0,1fr)}.sb{display:none}}
/* sem espaço para os dois: o painel cobre a conversa */
@container jana (max-width:679px){.lado,.lado.larga{position:absolute;inset:0;width:100%;border:0;z-index:3}.divisa{display:none}}
@container jana (max-width:999px){.hs.sob{position:absolute;inset:0 auto 0 0;width:min(320px,100%);z-index:4;box-shadow:18px 0 40px -18px rgb(0 0 0/.5)}}
@container jana (max-width:679px){.hs.sob{width:100%;border:0;box-shadow:none}.cam{max-width:16ch}}
/* conversa estreita ao lado do painel: o botão principal ocupa a linha e os outros dividem a de baixo */
@container chat (max-width:520px){.card .bt .btn.p{flex:1 1 100%}.card .bt .btn:not(.p){flex:1 1 auto;padding-inline:6px;white-space:nowrap}}
@container jana (max-width:600px){.top,.corpo{--t1:var(--fs-4);--t2:var(--fs-5);font-size:var(--t2)}
.top{gap:8px;padding:2px 6px 2px 12px;min-height:56px}.abre{gap:0}.abre button{width:40px}
.thread{padding:4px 12px 10px}.comp{padding-inline:12px}.pe{display:none}.faz{width:calc(100% - 24px)}
.manha{padding:12px}.manha h2{font-size:var(--t4)}
.card .bt .btn.p{flex:1 1 100%}.card .bt .btn:not(.p){flex:1 1 auto;padding-inline:6px;white-space:nowrap}
.lc{padding-inline:12px}.lt{padding-left:12px}.campo input,.lado .campo input,.cp,.row select{font-size:16px}}
/* toque: alvo de dedo em qualquer largura; com mouse fica compacto */
@media(pointer:coarse),(max-width:600px){.card .bt .btn,.abre button,.lt button{min-height:44px}.hs .hi,.hs .cp,.btn.m1,.gx .btn,.fo{min-height:40px}.pb{height:44px}.pb input{font-size:16px}.fb{height:40px;min-width:40px}.lb>.fb{height:44px;min-width:44px}.fp{top:48px}.hl .gh button{width:40px;height:40px}.lk{min-height:30px}.campo button{width:42px;height:42px}.campo button.dt{height:40px;padding:0 10px}.t{padding-block:10px}}
/* tela baixa (celular deitado): a altura vai para a conversa */
@media(max-height:500px){.top,.lt{min-height:40px}.abre button,.lt button{min-height:38px}.pe:not(.voz){display:none}}
@media(prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
/* resumo da manhã recolhido, como na tela viva */
.resumo{margin-top:4px;font-size:var(--fs-3)}.resumo summary{cursor:pointer;color:var(--accent-tx);width:max-content;display:list-item;list-style:disclosure-closed;min-height:0;border-top:0}.resumo[open] summary{list-style:disclosure-open}.resumo p{margin-top:4px;white-space:pre-line}
</style>

<div class="app">
<nav class="sb" aria-label="Navegação principal">
  <div class="emp">Gráfica Exemplo<small>Matriz</small></div>
  <a class="on" href="#conversa" aria-current="page" title="Jana"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="4" y="8" width="16" height="12" rx="3"/><path d="M12 8V4M9 13v2M15 13v2"/></svg><span>Jana</span><b id="nsb"></b></a>
  <a title="Visão geral"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 4v16h16M9 16v-4M13 16V9M17 16V6"/></svg><span>Visão geral</span></a>
  <a title="Atendimento"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 5h16v11H9l-5 4z"/></svg><span>Atendimento</span></a>
  <hr>
  <div class="g">Cadastro <span>›</span></div><div class="g">Comercial <span>›</span></div><div class="g">Finanças <span>›</span></div><div class="g">Fiscal <span>›</span></div><div class="g">Produção <span>›</span></div><div class="g">Estoque <span>›</span></div><div class="g">RH <span>›</span></div><div class="g">Sistema <span>›</span></div>
</nav>
<div class="main">
  <header class="top"><div class="hb"><button id="abh" data-a="hist" aria-controls="hs" aria-expanded="false" aria-label="Conversas" title="Conversas (Alt+Shift+C)" aria-keyshortcuts="Alt+Shift+C"></button></div><span class="av" aria-hidden="true">J</span><h1><button class="h1b" data-as="tudo" title="Voltar à conversa de hoje">Jana</button></h1><span class="cam" id="cam"></span><div class="abre" id="abre"></div><div class="abas" id="abt" role="group" aria-label="Abertos ao lado" hidden></div></header>
  <div class="fora" id="fora" role="alert" hidden><strong>A Jana não consegue responder agora</strong><span>A IA que ela usa parou de responder hoje às 14:05, por falta de crédito na conta da IA. Quando ela voltar, a Jana responde de novo.</span></div>
  <div class="corpo"><nav class="hs" id="hs" aria-label="Conversas" hidden></nav><div class="sp" id="sp" role="separator" tabindex="0" aria-orientation="vertical" aria-controls="hs" aria-label="Largura da lista" title="Arraste para mudar a largura da lista. Duplo clique volta ao padrão." hidden></div><section class="chat" id="chat" aria-label="Conversa com a Jana"></section><div class="divisa" id="divisa" role="separator" tabindex="0" aria-orientation="vertical" aria-controls="lado" aria-label="Largura do painel" title="Arraste para dividir. Dois cliques voltam ao padrão."></div><aside class="lado" id="lado" hidden></aside></div>
</div>
</div>
<div id="live" class="so-leitor" aria-live="polite"></div>

<script>
{
const $=s=>document.querySelector(s),$$=s=>[...document.querySelectorAll(s)];
/* IA fora: a faixa avisa e o campo trava, para a pessoa não escrever algo que vai falhar */
const FORA=new URLSearchParams(location.search).has('iafora');if(FORA)$('#fora').hidden=false;
const esc=s=>String(s).replace(/[&<>"']/g,c=>'&#'+c.charCodeAt(0)+';');
const ic=(p,c='')=>\`<svg class="\${c}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="\${p}"/></svg>\`;
/* ícone de cada módulo na lista de conversas; _ = canal criado pela pessoa */
const MI={cob:'M12 3a9 9 0 1 0 0 18a9 9 0 0 0 0-18M15 9.5c-.5-1-1.6-1.5-3-1.5c-1.7 0-3 .8-3 2s1 1.7 3 2s3 .8 3 2s-1.3 2-3 2c-1.4 0-2.5-.5-3-1.5M12 6.5v11',ven:'M3 4h2l2.4 11h10.2l2-8H6.2M9 20a1 1 0 1 0 0-.01M17 20a1 1 0 1 0 0-.01',prod:'M7 8V4h10v4M7 17H5a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M7 14h10v6H7z',est:'M12 3l8 4.5v9L12 21l-8-4.5v-9zM4 7.5l8 4.5l8-4.5M12 12v9',fis:'M7 3h7l4 4v14H7zM14 3v4h4M10 12h5M10 16h5',sis:'M4 14v-2a8 8 0 0 1 16 0v2M4 14h3v5H5a1 1 0 0 1-1-1zM20 14h-3v5h2a1 1 0 0 0 1-1z',cham:'M4 8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4zM14 6v12',cad:'M12 12a4 4 0 1 0 0-8a4 4 0 0 0 0 8M5 20a7 7 0 0 1 14 0',rh:'M9 11a3.5 3.5 0 1 0 0-7a3.5 3.5 0 0 0 0 7M3 20a6 6 0 0 1 12 0M16 4.5a3.5 3.5 0 0 1 0 6.5M18 14.5a6 6 0 0 1 3 5.5',cfg:'M4 7h10M18 7h2M4 17h4M12 17h8M16 5v4M10 15v4',_:'M9 4L7 20M17 4l-2 16M4 9h16M3 15h16'};
const REL='M12 7v5l3 2M21 12a9 9 0 1 1-18 0a9 9 0 0 1 18 0',SOBE='M12 19V5M6 11l6-6 6 6',MAIS='M12 5v14M5 12h14',X='M7 7l10 10M17 7L7 17',BAL='M4 5h16v11H9l-5 4z';
const CHECK=ic('M5 12l5 5 9-10','ok'),NADA=ic('M6 12h12'),SETA=ic('M9 6l6 6-6 6','seta'),RELOGIO=ic(REL),ALERTA=ic('M12 8v5M12 16.5v.1M21 12a9 9 0 1 1-18 0a9 9 0 0 1 18 0','ruim');
const FEITO={msg:'mensagem enviada',compra:'pedido feito',pagar:'pagamento aprovado',nota:'nota emitida',preco:'preço mudado',cham:'aprovado',canal:'reconexão aberta',ajuste:'estoque ajustado'};
const pl=(n,a,b)=>n+' '+(n===1?a:b);
const min=t=>t.toLowerCase().replace(/r\\$/g,'R$');
const agora=()=>new Date().toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'});
/* anel de estado: w espera você · a trabalhando · f pronta */
const anel=(c,p)=>\`<svg class="an \${c}" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><circle cx="10" cy="10" r="7" opacity=".25"/><circle cx="10" cy="10" r="7" pathLength="100" stroke-dasharray="\${p} 100" transform="rotate(-90 10 10)"/></svg>\`;

/* h:1 = precisa ser hoje · k = tipo · e = se esperar · src = de onde saiu */
/* assunto de uma linha ([W] 2026-12-30: "o assunto vai ser gerado sempre para ficar em uma linha"): a Jana gera um título curto (campo c / up) para cada linha da lista, que cabe sem corte; o texto inteiro fica na conversa e na dica.
   curto() é o gerador de reserva do protótipo para o que nasce na hora: tira a pergunta e o artigo do começo e para na última palavra que cabe */
const CUR={'Por que a margem do cartão de visita caiu?':'Margem do cartão','Separe os clientes de fachada do ano':'Clientes de fachada','Quanto falta para a meta do mês?':'Meta do mês','Quantos metros de lona usamos em novembro?':'Lona de novembro'};
const curto=(s,n)=>{s=String(s||'').trim();if(CUR[s])return CUR[s];if(s.length<=n)return s;let w=s.replace(/[?.!…]+$/,'').replace(/^(por que|o que|quanto|quantos|quantas|quais|qual|como|lembre que|separe|me mostre|confira|conferir|veja|audite)\\s+/i,'').replace(/^(a|o|as|os|um|uma)\\s+/i,'').split(/\\s+/),r='';for(const x of w){if((r+' '+x).trim().length>n)break;r=(r+' '+x).trim();}r=r.replace(/(\\s+(de|do|da|dos|das|e|em|no|na|a|o|para|por|com|que))+$/i,'')||s.slice(0,n);return r[0].toUpperCase()+r.slice(1);};
const DEC=[
 {h:1,k:'msg',t:'Cobrar a Padaria Central',c:'Cobrar a Padaria',v:'R$ 1.840',q:'Venceu há 12 dias',w:'É o maior valor vencido da semana, e ela costuma pagar quando é lembrada.',e:'o atraso chega a 19 dias na semana que vem, e quinta já é o dia mais apertado do caixa.',f:[['Costuma pagar','3 dias após lembrete'],['Cliente há','4 anos'],['Último contato','25 de novembro']],pre:'WhatsApp para',dest:['Marta, financeiro','João, dono'],nome:['Marta','João'],m:'Oi, Marta! O boleto do banner da fachada venceu dia 2. Quer que eu mande a segunda via com a data de hoje?',a:'Mandar mensagem',r:'Cobrar até R$ 2.000',src:'contas a receber, pagamentos anteriores e WhatsApp'},
 {h:1,k:'msg',t:'Avisar a Clínica Sorriso do atraso',c:'Avisar a Clínica',v:'',q:'Entrega era hoje',w:'A impressora parou ontem à tarde. O adesivo termina amanhã às 10h.',e:'a clínica descobre sozinha que o adesivo não chegou.',f:[['Pedido','nº 1182'],['Atraso','1 dia'],['Cliente','Ainda não sabe']],pre:'WhatsApp para',dest:['Ana, recepção','Paulo, dentista'],m:'Bom dia! O adesivo das portas fica pronto amanhã às 10h, um dia depois do combinado. Podemos instalar às 14h?',a:'Mandar aviso',r:'Avisar atraso de 1 dia',src:'ordem de serviço nº 1182 e fila da impressora'},
 {h:0,k:'compra',t:'Comprar 2 rolos de lona 440 g',c:'Comprar lona 440 g',v:'R$ 980',q:'Acaba na quinta',w:'Há 3 pedidos na fila que usam essa lona. O preço é o mesmo da última compra.',e:'a lona acaba na quinta e 3 pedidos param. O último dia para pedir é amanhã.',f:[['Em estoque','6 metros'],['Uso por dia','2 metros'],['Entrega','Em 1 dia']],pre:'Pedido para',dest:['Lonas do Sul','Lonas Brasil'],m:'2 rolos de lona 440 g fosca, 1,60 m. Entrega até quarta-feira.',a:'Fazer o pedido',r:'Comprar material até R$ 1.000',src:'estoque, fila de produção e últimas compras'},
 {h:1,k:'pagar',t:'Pagar a conta de energia',c:'Pagar a energia',v:'R$ 1.260',q:'Vence hoje',w:'O valor está dentro do normal e há saldo no caixa.',e:'amanhã entra multa de 2%, cerca de R$ 25.',f:[['Média de 6 meses','R$ 1.230'],['No caixa','R$ 18.420'],['Depois de pagar','R$ 17.160']],a:'Aprovar pagamento',s0:'Pagamento sempre passa por você.',src:'contas a pagar e saldo do banco'},
 {h:0,k:'msg',t:'Retomar o orçamento do Mercado Bom Dia',c:'Orçamento Bom Dia',v:'R$ 3.450',q:'Sem resposta há 5 dias',w:'É a fachada em ACM. O cliente voltou a abrir o orçamento ontem.',e:'depois de sexta a instalação fica para janeiro.',f:[['Abriu','2 vezes'],['Última compra','Março'],['Instalação','Ainda cabe no mês']],pre:'WhatsApp para',dest:['Paulo, gerente','Rita, compras'],nome:['Paulo','Rita'],m:'Oi, Paulo! Ficou alguma dúvida sobre a fachada? Se fechar até sexta, consigo instalar ainda este mês.',a:'Mandar mensagem',r:'Retomar orçamentos parados',src:'orçamento nº 508 e aberturas do link'},
 {h:1,k:'nota',t:'Corrigir a nota da Auto Peças Lima',c:'Corrigir a nota',v:'R$ 720',q:'Recusada ontem',w:'Faltou a inscrição estadual. Achei o número no cadastro da Receita.',e:'o cliente fica sem nota de um material que já recebeu.',f:[['Nota','nº 3041'],['Motivo','Cadastro incompleto'],['Material','Já entregue']],para:'O que vou mudar',m:'Preencher a inscrição estadual no cadastro e emitir a nota de novo.',a:'Corrigir e emitir',s0:'Nota fiscal sempre passa por você.',src:'nota nº 3041 e cadastro da Receita'},
 {h:0,k:'preco',t:'Subir o preço do cartão de visita',c:'Subir preço cartão',v:'+ 6%',q:'Margem caiu para 18%',w:'O papel subiu duas vezes desde agosto e o preço ficou parado.',e:'cada mês com o preço atual custa cerca de R$ 70 de margem.',f:[['Papel subiu','11%'],['Preço parado desde','Agosto'],['Pedidos no mês','14']],para:'O que vou mudar',m:'Milheiro de R$ 89 para R$ 94, só em pedidos novos.',a:'Mudar o preço',s0:'Mudança de preço sempre passa por você.',src:'tabela de preços e notas de compra do papel'},
 {h:0,k:'msg',t:'Oferecer agendas à Escola Aprender',c:'Oferecer agendas',v:'R$ 640',q:'Comprou há 11 meses',w:'Ela faz agendas todo ano e ainda não pediu as do ano que vem.',e:'depois do dia 20 não dá para entregar antes das férias da escola.',f:[['Último pedido','160 agendas'],['Valor','R$ 640'],['Arte','Já temos']],pre:'WhatsApp para',dest:['Telefone da secretaria','Sônia, diretora'],m:'Oi! Já está na hora das agendas do ano que vem. Faço igual às do ano passado?',a:'Mandar mensagem',r:'Oferecer recompra',src:'pedidos do ano passado e artes salvas'},
 /* canal Chamados: o que o Claude resolveu e espera a decisão do dono. Números iguais aos de window.CHAMADOS (data.jsx) */
 {h:0,k:'cham',t:'Boleto pago aparece no extrato no mesmo dia',c:'Boleto no extrato',v:'',q:'Chamado 90, Financeiro',w:'O extrato só era montado de madrugada, por isso o boleto pago de dia ficava de fora até o outro dia.',e:'a Gráfica Exemplo continua conferindo os boletos à mão.',f:[['Quem pediu','Sílvia, Gráfica Exemplo'],['Testes','12 passaram'],['Risco','Baixo: só mostra, não muda valor']],para:'O que muda',m:'O boleto pago entra no extrato na hora, com o dia e o número do título.',a:'Pôr no ar',s0:'Mudança no sistema sempre passa por você.',src:'chamado 90 e extrato da conta'},
 {h:0,k:'cham',t:'Achar cliente pelo CNPJ com ponto',c:'Busca por CNPJ',v:'',q:'Chamado 89, Clientes',w:'A busca comparava o que a pessoa digita com o número sem ponto do cadastro.',e:'quem copia o CNPJ da nota acha que o cliente não existe e cadastra de novo.',f:[['Quem pediu','Renata, Vestuário Exemplo'],['Testes','8 passaram'],['Risco','Baixo: só muda a busca']],para:'O que muda',m:'A busca aceita o CNPJ com ou sem ponto, barra e traço.',a:'Pôr no ar',s0:'Mudança no sistema sempre passa por você.',src:'chamado 89 e cadastro de clientes'},
 {h:0,k:'cham',eq:1,t:'Botão de iniciar atrás do teclado no tablet',c:'Botão sob o teclado',v:'',q:'Chamado 88, Oficina',w:'Tentei três vezes e não consegui repetir o problema. Precisa de alguém com o tablet na mão.',e:'o mecânico continua fechando o teclado para achar o botão.',f:[['Quem pediu','Marcos, Oficina Exemplo'],['Tentativas','3, sem repetir'],['Quem pode pegar','Ana ou Rafael']],para:'O que proponho',m:'Passar para a equipe, com o mesmo número e o que eu já testei.',a:'Passar para a equipe',s0:'',src:'chamado 88 e tela da OS no tablet'},
 /* avisos do sistema que pedem a pessoa viram tarefa. u:1 = urgente: vem antes de tudo */
 {h:1,u:1,novo:1,k:'canal',t:'Reconectar o WhatsApp do Suporte',c:'WhatsApp parado',v:'',q:'Fora do ar desde as 9h40',w:'O celular do Suporte foi desconectado. 3 conversas de clientes estão paradas nesse número.',e:'quem escrever para o Suporte fica sem resposta.',f:[['Canal','Suporte'],['Parou','Hoje às 9h40'],['Conversas paradas','3']],a:'Abrir a reconexão',s0:'Ligar um número de WhatsApp sempre passa por você.',src:'aviso do sistema: canal de WhatsApp'},
 {h:0,novo:1,k:'ajuste',t:'Ajustar o estoque pela conferência',c:'Ajustar o estoque',v:'',q:'2 itens com diferença',w:'Na conferência de ontem faltaram 4 metros de lona 440 g e sobraram 2 rolos de vinil branco.',e:'o estoque do sistema continua diferente da prateleira.',f:[['Lona 440 g','Faltam 4 metros'],['Vinil branco','Sobram 2 rolos'],['Conferido por','Eliana']],a:'Ajustar o estoque',s0:'Ajuste de estoque sempre passa por você.',src:'aviso do sistema: conferência de estoque'}
].map((d,i)=>({...d,id:i,s:'aberta',dx:0,n:[]}));
/* por decisão: passos já feitos, passos depois do sim, e telas do sistema ligadas [caminho, título, campos, linha em destaque] */
const LIG=[
 [['Li os títulos vencidos da semana','Vi que ela paga depois de lembrada','Escrevi a mensagem'],['Mandar pelo WhatsApp','Esperar a resposta por 2 dias','Dar baixa quando o Pix cair'],[['Finanças › Contas a receber','Título 2231',[['Cliente','Padaria Central'],['Pedido','nº 1164, banner da fachada'],['Valor','R$ 1.840'],['Venceu em','2 de dezembro'],['Situação','Vencido']],3],['Cadastro › Clientes','Padaria Central',[['Contato','Marta, financeiro'],['Cliente desde','2022'],['Cuidado','Só depois das 10h']],2]]],
 [['Vi a impressora parada ontem','Refiz a previsão do adesivo','Escrevi o aviso'],['Mandar pelo WhatsApp','Marcar a instalação'],[['Produção › Ordens de serviço','Ordem 1182',[['Cliente','Clínica Sorriso'],['Item','Adesivo das portas'],['Prazo','Hoje'],['Previsão','Amanhã às 10h'],['Etapa','Impressão']],3]]],
 [['Medi o consumo de lona da semana','Conferi o preço da última compra'],['Mandar o pedido','Conferir a entrega','Dar entrada no estoque'],[['Estoque › Produtos','Lona 440 g fosca 1,60 m',[['Em estoque','6 metros'],['Mínimo','15 metros'],['Reservado','6 metros em 3 pedidos']],0],['Compras › Pedidos','Última compra',[['Fornecedor','Lonas do Sul'],['Quantidade','2 rolos'],['Valor','R$ 980'],['Data','3 de novembro']],2],['Compras › Pedidos','Pedido novo',[['Situação','Rascunho da Jana, não salvo']],0,[['Fornecedor','vazio','Lonas do Sul'],['Produto','vazio','Lona 440 g fosca 1,60 m'],['Quantidade','vazio','2 rolos']]]]],
 [['Comparei com os últimos 6 meses','Conferi o saldo do banco'],['Pagar','Guardar o comprovante'],[['Finanças › Contas a pagar','Conta de energia',[['Valor','R$ 1.260'],['Vencimento','Hoje'],['Forma','Boleto'],['Situação','Aberta']],1]]],
 [['Vi que o orçamento foi aberto de novo','Conferi a agenda de instalação','Escrevi a mensagem'],['Mandar pelo WhatsApp','Esperar a resposta por 2 dias'],[['Comercial › Orçamentos','Orçamento 508',[['Cliente','Mercado Bom Dia'],['Item','Fachada em ACM'],['Valor','R$ 3.450'],['Aberto pelo cliente','2 vezes, a última ontem'],['Situação','Sem resposta']],3]]],
 [['Li o motivo da recusa','Achei a inscrição estadual na Receita'],['Corrigir o cadastro','Emitir a nota de novo','Mandar ao cliente'],[['Fiscal › Notas','Nota 3041',[['Cliente','Auto Peças Lima'],['Valor','R$ 720'],['Situação','Recusada'],['Motivo','Falta a inscrição estadual']],3],['Cadastro › Clientes','Auto Peças Lima',[['Inscrição estadual','Em branco'],['Cidade','Conferida na Receita']],0]]],
 [['Comparei as notas de compra do papel','Recalculei a margem'],['Mudar a tabela','Avisar o balcão'],[['Cadastro › Produtos','Cartão de visita, milheiro',[['Preço hoje','R$ 89'],['Preço novo','R$ 94'],['Margem hoje','18%']],1]]],
 [['Achei o pedido do ano passado','Conferi que a arte está salva','Escrevi a mensagem'],['Mandar pelo WhatsApp','Montar o pedido se ela aceitar'],[['Comercial › Pedidos','Pedido do ano passado',[['Cliente','Escola Aprender'],['Item','160 agendas'],['Valor','R$ 640'],['Arte','Salva']],1]]],
 [['Li o relato da Sílvia','Achei a causa: o extrato só era montado de madrugada','Fiz a correção','Rodei os 12 testes'],['Pôr no ar','Conferir no sistema','Responder à Sílvia e concluir o chamado'],[['Chamados › Em andamento','Chamado 90',[['Módulo','Financeiro'],['Empresa','Gráfica Exemplo'],['Relato','Boleto pago não aparece no extrato no mesmo dia'],['Situação','Espera você']],3],['Finanças › Extrato','Extrato da conta',[['Antes','Boleto aparece no outro dia'],['Depois','Boleto aparece na hora']],1]]],
 [['Li o relato da Renata','Achei a causa na busca','Fiz a correção','Rodei os 8 testes'],['Pôr no ar','Conferir no sistema','Responder à Renata e concluir o chamado'],[['Chamados › Em andamento','Chamado 89',[['Módulo','Clientes'],['Empresa','Vestuário Exemplo'],['Relato','CNPJ com ponto não acha ninguém'],['Situação','Espera você']],3]]],
 [['Li o relato do Marcos','Tentei repetir em 3 tamanhos de tela'],['Passar para a equipe','Avisar você quando alguém pegar'],[['Chamados › Em andamento','Chamado 88',[['Módulo','Oficina'],['Empresa','Oficina Exemplo'],['Relato','Botão fica atrás do teclado'],['Situação','Espera você']],3]]],
 [['Vi que o canal Suporte parou de responder','Contei as conversas paradas'],['Abrir a reconexão do canal','Avisar você quando o número voltar'],[['Atendimento › Canais','Suporte',[['Situação','Desconectado'],['Parou','Hoje às 9h40'],['Conversas paradas','3']],0]]],
 [['Li a conferência de ontem','Comparei com o estoque do sistema'],['Baixar 4 metros de lona','Dar entrada em 2 rolos de vinil'],[['Estoque › Conferência','Conferência de ontem',[['Lona 440 g','Faltam 4 metros'],['Vinil branco','Sobram 2 rolos'],['Situação','Esperando ajuste']],2]]]];

/* dentro do sistema (window.__go), a tela ligada abre a tela de verdade pelo caminho dela no menu */
/* Ampliar: a tela cobre a conversa (que continua viva por baixo), como no estreito; sai ao voltar para Resumo ou fechar */
const amplia=v=>{cheia=v;$('#lado')?.classList.toggle('cheia',v);const b=$('#lado [data-amplia]');if(b){b.setAttribute('aria-pressed',v);b.textContent=v?'Voltar para o lado':'Ampliar';}};
const roTela=new ResizeObserver(es=>es.forEach(x=>x.target.style.setProperty('--s',Math.max(.75,Math.min(1,x.contentRect.width/1300)).toFixed(3))));
/* Resumo | Tela (como na producao, UC-JUNICA-32): Tela abre a mesma rota do sistema num quadro, sem o menu (?lado=) */
let vtela='resumo',cheia=false;const ladoUrl=r=>{const u=new URL(location.href);u.searchParams.set('lado',r);u.hash='';return u.href;};
const ROTA={'Finanças › Contas a receber':'fin-receber','Finanças › Contas a pagar':'fin-pagar','Cadastro › Clientes':'clientes','Cadastro › Produtos':'produtos','Produção › Ordens de serviço':'os','Estoque › Produtos':'estoque','Compras › Pedidos':'cmp-pedidos','Comercial › Orçamentos':'venda-cotacoes','Comercial › Pedidos':'venda-pedidos','Fiscal › Notas':'nfe','Chamados › Em andamento':'voz','Finanças › Extrato':'fin-extrato'};
/* passos: 1 feito · 2 agora · 0 depois. ver = o que ela está olhando */
const TAR=[
 {t:'Levantar clientes que pararam de comprar',c:'Clientes que pararam',p:'Lendo os últimos pedidos',ver:['Vendas › Pedidos',['Farmácia Vida|último pedido em março','Academia Força|último pedido em abril','Pet Amigo|último pedido em maio']],d:[[1,'Separar quem comprou no ano'],[1,'Tirar quem tem pedido aberto'],[2,'Ler os últimos pedidos'],[0,'Montar a lista com uma sugestão para cada um']]},
 {t:'Comparar o preço da lona em 3 fornecedores',c:'Preço da lona',p:'Falta 1 fornecedor responder',ver:['Compras › Cotações',['Lonas do Sul|R$ 490 o rolo','Plast Center|R$ 515 o rolo','Lonas Brasil|esperando resposta']],d:[[1,'Pedir os preços'],[2,'Esperar a Lonas Brasil'],[0,'Mostrar a comparação']],fim:['A Lonas Brasil respondeu e a comparação está pronta. A Lonas do Sul continua mais barata, e entrega em 1 dia.',{t:'Preço da lona em 3 fornecedores',l:[['Fornecedor','Rolo','Entrega'],['Lonas do Sul','R$ 490','1 dia'],['Lonas Brasil','R$ 505','3 dias'],['Plast Center','R$ 515','2 dias']]}]}];
const AVI=[['O ticket médio caiu 14% nesta semana','Foram 9 vendas abaixo de R$ 80, quase todas no balcão.'],['A lona 440 g acaba em 3 dias','No ritmo de dezembro. O último pedido levou 5 dias para chegar.']];
const RES={venc:'R$ 7.960',cli:6,normal:'Dentro do normal',media:'R$ 6.900',rend:[9,12],sem:[4,12]};
/* avisos do sistema ([W] 2026-12-30: "avisos pode ser um assunto? decisões são tarefas?"): o que pede a pessoa é TAREFA (entra em DEC, com u:1 se for urgente) e conta no assunto dela;
   o que é só para saber mora na linha Avisos da lista de conversas, sem número. Não há sino na barra. h = quando · pg = pergunta pronta · reg/rq = regra que dá para criar */
const AVS=[
 {as:'ven',h:'14h',t:'A loja virtual sincronizou 12 vezes hoje, sem erro',c:'Loja virtual sem erro',pg:'O que a loja virtual sincronizou hoje?',reg:'Loja virtual avisa só quando der erro',rq:'Quer que eu pare de avisar cada sincronização da loja virtual e avise só quando der erro?'},
 {as:'cob',h:'11h20',t:'3 boletos foram pagos e já estão baixados',c:'3 boletos pagos',pg:'Quem pagou hoje?'},
 {as:'est',h:'8h05',t:'A conferência de estoque de ontem terminou',c:'Conferência terminou',pg:'O que deu diferença na conferência de estoque?'}];
/* aviso = mensagem não lida que não pede nada ([W] 2026-12-30: "avisos são mensagens de assuntos não lidos?"). Abrir o canal ou tocar nela tira daqui; o que pede a pessoa é tarefa e não entra */
const avisosVista=()=>{const n=AVS.filter(x=>!x.l);return '<div class="manha"><h2>Avisos</h2><p class="dim">Mensagens que você ainda não viu e que não pedem nada. Depois de abertas, ficam só na conversa do canal.</p></div>'+(n.length?'<div>'+n.map(x=>'<button class="t so" data-q="'+esc(x.pg)+'" data-avl="'+AVS.indexOf(x)+'"><strong>'+x.t+'</strong><span class="dim">'+x.h+'</span><small>'+assunto(x.as).n+' · toque para perguntar</small></button>').join('')+'</div>':'<div class="feito">'+CHECK+'<span>Nenhuma mensagem não lida.</span></div>')+(AVS.some(x=>x.reg&&!x.rg)?'<p><button class="btn m1" data-a="avregra">Não avisar o que deu certo</button></p>':'');};
const ROT=[{t:'Resumo da manhã',p:'Todo dia às 6h'},{t:'Lista de quem está devendo',p:'Todo dia 5'}];
const SUG=[{t:'Preparar as agendas de fim de ano',p:'12 clientes compraram no ano passado. Separo a lista e escrevo as mensagens.',d:['Separar os 12 clientes','Escrever as mensagens']},{t:'Juntar as entregas do centro numa viagem',p:'São 4 entregas em dois dias. Dá para fazer todas na quarta.',d:['Conferir os endereços','Montar a rota']},{t:'Pedir avaliação a quem recebeu na semana',p:'9 clientes receberam e não reclamaram de nada.',d:['Separar os 9 clientes','Escrever o pedido']}];
const CONF=[['Ótica Visão','R$ 410','Caiu um Pix de mesmo valor no dia 9'],['Bar do Zé','R$ 275','O celular do cadastro é de outra pessoa'],['Studio Fit','R$ 890','O boleto está R$ 90 acima do pedido']].map(([n,v,m])=>({n,v,m,r:''}));
const FIZ=[['7h40','Liguei 4 pagamentos recebidos aos boletos certos'],['6h15','Li 14 mensagens novas: 2 viraram decisão para você'],['6h','Escrevi as 4 mensagens que estão na sua fila']];
/* arquivos: l = linhas de tabela, p = parágrafos */
/* nv = ainda não aberto */
const DOCS=[
 {t:'Pontos para a reunião com a Escola Aprender',q:'Hoje às 6h',p:['Ela pediu 160 agendas no ano passado. O pedido deste ano ainda não veio.','A diretora é a Sônia. Quem aprova a arte é a secretaria.','Vale oferecer a mesma arte com a capa nova. O prazo seguro para pedir é dia 20.']},
 {t:'Ordens de serviço atrasadas',q:'Ontem às 16h40',l:[['Ordem','Cliente','Motivo','Atraso'],['1176','Mercado Central','Falta lona','2 dias'],['1179','Studio Fit','Falta lona','1 dia'],['1180','Ótica Visão','Falta tinta','1 dia'],['1171','Bar do Zé','Espera a arte','4 dias']]},
 {t:'Notas de novembro conferidas',q:'Sexta-feira',l:[['Situação','Notas'],['Autorizadas','61'],['Recusadas','1 (nº 3041, Auto Peças Lima)']]}];
const NOVO={orc:{t:'Orçamento: banner de 3 x 1 m',q:'Agora',l:[['Item','Conta','Valor'],['Lona 440 g impressa','3 m² x R$ 65','R$ 195'],['Ilhós nas bordas','8 x R$ 2','R$ 16'],['Total','','R$ 211']]},
 rel:{t:'Vendas de dezembro até hoje',q:'Agora',l:[['Semana','Vendas'],['1 a 6','R$ 27.590'],['7 a 13','R$ 21.310'],['Total','R$ 48.900']]}};
/* último campo 1 = dois compromissos disputam o mesmo carro */
const AG=[['9h','Reunião com a Escola Aprender','Preparei 3 pontos',0],['14h','Instalação na Prefeitura','Carro da empresa',0],['14h','Entrega no Studio Fit','Mesmo carro, mesma hora',1]];
const CX=[['hoje',18.4],['ter',21.1],['qua',15.6],['qui',6.2],['sex',17.9],['sáb',24.8],['dom',24.8]];
/* o que antes abria junto agora responde a uma pergunta. Último campo = assunto */
const RESP=[
 /* quem responde por uma área não vê metas, caixa, margem nem preço (ficam com o dono) */
 [/whats.*(caiu|fora|no ar)/i,'O WhatsApp do Suporte saiu do ar hoje às 9h40: o aparelho foi desconectado. As 3 conversas abertas nesse número estão paradas. Para voltar, alguém precisa ler o código de novo em Atendimento › Canais.','','','sis'],
 [/loja virtual|sincroniz/i,'A loja virtual mandou 12 avisos hoje, todos de sincronização que deu certo: entraram 9 pedidos novos e o estoque de 31 produtos foi atualizado. Nenhum erro. Se quiser, passo a avisar só quando der erro.','','','ven'],
 [/confer.ncia de estoque|deu diferen/i,'A conferência de ontem achou diferença em 2 itens: lona 440 g (faltam 4 metros) e vinil branco (sobram 2 rolos). Nada muda no estoque até você aprovar o ajuste.','','','est'],
 [/quem pagou/i,'Três boletos foram pagos hoje: Bar do Zé, Studio Fit e Escola Aprender. Já estão baixados no Financeiro.','','','cob'],
 [{test:q=>!!VIS&&/\\bmetas?\\b|margem|pre[çc]o|caixa/i.test(q)},()=>\`Isso fica com o dono da empresa. Com você estão \${juntar(areasDe(VIS)).toLowerCase()}.\`],
 [/\\bmetas?\\b/i,()=>\`Das \${M.length} metas de dezembro:<ul>\${M.map(m=>\`<li>\${esc(m.n)}: <b>\${val(m.at,m.u)}</b> de \${val(m.al,m.u)}</li>\`).join('')}</ul>\`,'metas','Abrir as metas'],
 [/agenda (de|para) hoje|compromisso/i,()=>\`Hoje você tem:<ul>\${AG.map(a=>\`<li>\${a[0]}: \${a[1]}</li>\`).join('')}</ul>\${AG.some(a=>a[3])?'A instalação e a entrega das 14h usam o mesmo carro.':''}\`,'ag','Ver a agenda'],
 [/quem (responde|cuida)|equipe|passar (para|a [aá]rea)/i,()=>VIS?\`Você responde por \${juntar(areasDe(VIS)).toLowerCase()}. O resto fica com o dono da empresa.\`:\`\${QR.some(Boolean)&&PLANO==='pro'?\`Hoje \${juntar([...new Set(QR.filter(Boolean))].map(q=>\`\${EQ[q]} responde por \${juntar(areasDe(q)).toLowerCase()}\`))}. O resto vem para você.\`:'Hoje todas as tarefas vêm para você.'} Pagamento, preço e margem ficam sempre com você.\`,'qrs','Ver quem responde'],
 [/chamado|ningu[ée]m pegou/i,()=>\`<b>3 chamados</b> chegaram e ainda não têm ninguém: um de Compras, um de Vendas e um de Vestuário. O mais antigo é de ontem.\`,'','','cham'],
 [/noite|madrugada/i,()=>\`Enquanto você descansava:<ul>\${FIZ.map(([h,t])=>\`<li>\${h}: \${t}</li>\`).join('')}</ul>\`],
 [/caixa|semana/i,()=>'O caixa está em <b>R$ 18.420</b>. Até domingo entram R$ 31.250 e saem R$ 24.900. O dia mais apertado é quinta-feira, quando ele chega a R$ 6.200.'+grafico(),'','','cob'],
 [/dev|cobr|receb/i,'Há <b>R$ 7.960</b> vencidos, de 6 clientes. A maior é a Padaria Central, com R$ 1.840. Outras cobranças estão paradas em Financeiro › A conferir até alguém olhar.','conferir','Abrir A conferir','cob'],
 [/atras|produ|entreg/i,'<b>2 pedidos</b> podem atrasar: o adesivo da Clínica Sorriso, hoje, e a lona do Mercado Central, amanhã. Já escrevi o aviso para a clínica.','','','prod']];
const HIST=[['Ontem','Por que a margem do cartão de visita caiu?','O papel subiu 11% em duas altas, em agosto e outubro, e o preço de venda ficou parado.'],['Ontem','Separe os clientes de fachada do ano','São 23 clientes. Os cinco maiores somam 61% do valor.'],['Sexta','Quanto falta para a meta do mês?','Faltavam R$ 36.400 na sexta-feira, com 12 dias úteis pela frente.'],['Sexta','O Bar do Zé pagou?','Ainda não. O celular do cadastro é de outra pessoa, por isso parei a cobrança.'],['Quinta','Quantos metros de lona usamos em novembro?','46 metros, 8 a mais que em outubro.']];
const M=[{n:'Vendas do mês',at:48900,al:80000,u:'R$'},{n:'Receber no prazo',at:84,al:90,u:'%',o:'Faltam 2 clientes pagarem para bater a meta'},{n:'Entregas no dia',at:92,al:95,u:'%',o:'4 atrasos no mês, 3 por falta de material'}];
const PODE=[['Cobrar cliente',['Sempre pergunta','Sozinha até R$ 500','Sozinha até R$ 2.000']],['Avisar atraso de entrega',['Sempre pergunta','Sozinha até 1 dia de atraso']],['Retomar orçamento',['Sempre pergunta','Sozinha']],['Pedir material',['Sempre pergunta','Sozinha até R$ 1.000']],['Oferecer recompra',['Sempre pergunta','Sozinha']]];
const PV=[0,0,0,0,0],REGRA={0:[0,2],1:[1,1],2:[3,1],4:[2,1],7:[4,1]},perg=new Set();
/* Quem responde por cada área (ADR 0506, produção #12873): o dono escolhe uma pessoa da empresa; ela recebe
   as tarefas da área na conversa dela e decide. O dono continua vendo tudo. Pagamento, preço e margem ficam com ele. */
const EQ=['Você','Eliana','Rafael','Bruna'];
const AREA=[['Financeiro','Cobrança, lembrete de vencimento, extrato e furo de caixa'],['Fiscal','Nota recusada, manifestação, certificado e NFS-e da mensalidade'],['Produção','OS atrasada, arte esperando o cliente, instalação e refugo'],['Compras','Fornecedor atrasado e reposição de estoque'],['Comercial','Orçamento parado, cliente sumido, WhatsApp e e-mail sem resposta'],['Pessoas','Ponto e férias']];
const QR=[1,1,2,0,0,0];
/* área de cada decisão de DEC (índice em AREA; -1 = sempre com o dono: pagamento e preço). VOLTA = passou de um dia sem resposta e voltou ao dono */
const AR=[0,2,3,-1,4,1,-1,4,-1,-1,-1,-1,-1],VOLTA=new Set([1]);let VIS=0;
const juntar=a=>a.length>1?a.slice(0,-1).join(', ')+' e '+a[a.length-1]:a[0]||'';
const areasDe=v=>AREA.filter((a,i)=>QR[i]===v).map(a=>a[0]);
const comQuem=d=>PLANO==='pro'&&AR[d.id]>=0?QR[AR[d.id]]:0;
/* o dono vê o que é dele, o que voltou e o que ele pegou; quem responde vê só as próprias áreas */
const vejo=d=>VIS?comQuem(d)===VIS:!comQuem(d)||VOLTA.has(d.id)||!!d.meu;
/* avisos de quem responde por uma área */
const AVR=[['Quando chegar uma tarefa sua, no WhatsApp',true],['Resumo das suas áreas às 7h, no WhatsApp',false],['Quando uma tarefa sua ficar parada desde ontem',true]];
const CLI=[['Padaria Central','Falar com a Marta, só depois das 10h'],['Prefeitura','Nunca cobrar por WhatsApp']];
const JEITO=['Chama pelo primeiro nome','Frases curtas','Termina com uma pergunta','Sem emoji'];
const MEM=['Não cobrar às segundas-feiras antes das 10h','Entrega no centro só depois das 9h','Dezembro é o mês das agendas'];
const AV=[['Resumo da manhã no WhatsApp, às 6h',true],['Quando surgir algo urgente',true],['Quando uma tarefa terminar',true]];

/* pn = painel aberto · sub = detalhe dentro dele · segue = a pessoa quis ver o que não é para hoje */
let ABAS_DE={},ON_DE={},pn='',sub=null,volta=null,atual=0,modo='',segue=false,aviso=false,rasc='',visto=-1,pausa=false,seq=0,mEd=-1,memEd=-1,docEd=false,verDoc=-1,menu=false,recolhe=false,MCONF=-1;
const MODS=[{m:'Vendas',r:'Mostrar o desconto no pedido impresso',v:1},{m:'Produção',r:'Baixar o estoque quando a OS termina',v:0,risco:'Mexe no estoque de todos os pedidos daqui para frente.'}];
/* conversas por assunto: cada uma guarda as suas mensagens, as suas decisões e o que foi combinado só nela */
/* Ajustes › Registro (UC-JUNICA-58): o que foi aprovado, só leitura. [tipo, o quê, quem, por onde, quando, desfeita] */
const REG=[['Cobrança','Cobrar o Bar do Zé','Eliana','pelo título no Financeiro','18/12 às 15:30',0],['Cobrança','Cobrar a Padaria Central','Você','pelo celular','17/12 às 09:12',0],['Lembrete antes do vencimento','Lembrar a Gráfica Norte do boleto de amanhã','Sua regra "faz e me avisa"','na tela','16/12 às 18:00',0],['Recado','Avisar o fornecedor da lona','Você','pelo WhatsApp','16/12 às 10:40',1]];
const ASS=[
 {k:'tudo',n:'Tudo'},
 {k:'avi',n:'Avisos',av:1,mem:[]},
 /* lista como caixa de entrada ([W] 2026-12-30, "faz a versão"): up = prévia da última mensagem · nl = ainda não vista (nome em negrito) · canal sem ult não teve movimento e fica em Outros módulos */
 /* ult/uh = última mensagem recebida no canal: a lista vem ordenada por ela, a mais recente em cima ([W] 2026-12-30: "quero ordenado pela última mensagem recebida") */
 /* canais = módulos do sistema, com os nomes do menu ([W] 2026-12-30: "cada módulo do sistema pode ser um canal") */
 {k:'cob',up:'3 boletos pagos',nl:0,ult:680,uh:'11h20',n:'Finanças',d:[0,3],mem:['Primeiro lembrete só 2 dias depois de vencer','Cliente com mais de 2 anos recebe mensagem, não ligação','Conta de consumo paga no dia do vencimento'],u:3},
 {k:'ven',up:'Loja sem erro',nl:0,ult:840,uh:'14h',n:'Comercial',d:[4,6,7],mem:['Orçamento parado volta no 5º dia','Sincronização da loja virtual que deu certo não precisa de aviso'],u:1,dica:'Faça um relatório das vendas do mês'},
 {k:'prod',up:'Aviso de atraso',nl:0,ult:360,uh:'6h',n:'Produção',d:[1],mem:['Adesivo de porta leva 1 dia a mais no calor','Avisar o cliente assim que o prazo mudar'],u:4,dica:'O que pode atrasar?'},
 {k:'est',up:'Diferença em 2 itens',nl:0,ult:485,uh:'8h05',n:'Estoque',d:[2,12],mem:['Lona 440 g: pedir quando faltar menos de 15 metros'],dica:'O que deu diferença na conferência de estoque?'},
 {k:'fis',dia:'Ontem',up:'Nota recusada',nl:0,ult:-420,uh:'ontem',n:'Fiscal',d:[5],mem:['Nota fiscal sempre passa por você']},
 {k:'sis',up:'WhatsApp fora do ar',nl:0,ult:580,uh:'9h40',n:'Atendimento',d:[11],mem:['O WhatsApp do Suporte é o número dos clientes'],dica:'O WhatsApp está no ar?'},
 {k:'cad',n:'Cadastro',mem:[]},
 {k:'rh',n:'RH',mem:[]},
 {k:'cfg',n:'Sistema',mem:[]},
 {k:'cham',dia:'Ontem',up:'3 chamados esperam',nl:0,ult:-600,uh:'ontem',n:'Chamados',d:[8,9,10],mem:['O Claude tenta primeiro. Se não conseguir, a equipe pega'],dica:'Quais chamados ainda ninguém pegou?'}];
/* cada conversa anterior abre inteira e continua de onde parou; "h" separa conversa de assunto */
HIST.forEach((h,i)=>ASS.push({k:'h'+i,n:h[1],h:1,dia:h[0]}));
const REV='M4 5v5h5M4.6 10a8 8 0 1 1-.4 4M12 8v4l3 2',LAP='M4 20h4L19 9l-4-4L4 16zM13 7l4 4';
/* cada conversa guarda as próprias abas, como cada sessão no Claude Code */
const AB=()=>ABAS_DE[as]||(ABAS_DE[as]=[]);
let as='tudo',novoAs=false,hAb=false,bus='';
/* assuntos em árvore ([W] 2026-12-30: "o assunto deve ser um treelist"): cada assunto abre e mostra as tarefas e os avisos dele */
let FIL='',FES='',FAB=false,LW=248;try{LW=Math.min(480,Math.max(200,+localStorage.getItem('jana.lista')||248))}catch{}
/* os sete estados de uma tarefa da pessoa ([W] 2026-12-30: "todos os estados cores para ela se achar nas tarefas dela"). Cada um tem cor E forma, para não depender só da cor.
   A tela é de quem usa: só entram as tarefas dela (vejo()); o que é de outro módulo ou pessoa fica na tela do módulo */
const PONTO='M12 7a5 5 0 1 0 0 10a5 5 0 0 0 0-10',ARO='M21 12a9 9 0 1 1-18 0a9 9 0 0 1 18 0';
const EST={nova:['Nova',PONTO],esp:['Esperando você',PONTO],trab:['A Jana está trabalhando',PONTO],pronta:['Pronta para conferir',ARO+'M8.5 12.5l2.5 2.5l4.5-5'],adi:['Adiada',ARO+'M10 9v6M14 9v6'],conc:['Concluída','M5 12.5l4.5 4.5L19 7.5'],trav:['Travada',ARO+'M9 9l6 6M15 9l-6 6']};
/* o estado sai dos dados, não de marca à mão: decidida = concluída · "depois" = adiada · a Jana tentou e não conseguiu (eq) = travada · chamado que ela resolveu e espera o seu sim = pronta · ainda não aberta = nova · o resto espera você.
   "A Jana está trabalhando" são as tarefas dela (TAR), que entram na lista como linhas próprias */
const est=d=>d.s==='sim'||d.s==='nao'?'conc':d.s==='depois'?'adi':d.eq?'trav':d.k==='cham'?'pronta':d.novo?'nova':'esp';
/* conferência pedida pela pessoa: ela abre uma tarefa, a Jana pesquisa e traz os dados ([W]: "se ele quiser auditar algo abre uma tarefa e a ia pesquisa") */
const PED=[];
/* ordem da lista = chegada ([W] 2026-12-30: "é por ordem de chegada os assuntos tudo igual"): o último que chegou em cima; urgente não sobe, concluída não desce e decidir não muda ninguém de lugar.
   Hora em minutos do dia, negativa = ontem; o que nasce durante o uso recebe a vez seguinte. Decisão sem hora própria chegou no resumo das 6h */
let vez=1e6;const CHEGA={11:580,12:486,5:-420,8:-600,9:-601,10:-602},chega=d=>CHEGA[d.id]??360-d.id/100,minutos=h=>{const [a,b]=h.split('h');return a*60+ +(b||0);},naVez=x=>x.o??=++vez;
TAR.forEach((x,i)=>x.o=420-i);ASS.filter(a=>a.h).forEach((a,i)=>a.o=-700-i);
const semAc=s=>String(s||'').normalize('NFD').replace(/[\\u0300-\\u036f]/g,'').toLowerCase();
/* a pesquisa é de verdade, sobre os dados que o protótipo tem: procura as palavras do pedido nas tarefas, nos avisos, no que a Jana notou e no que foi combinado em cada módulo, e traz cada achado com a origem */
const pesquisa=p=>{const pal=[...new Set(semAc(p).split(/[^a-z0-9%]+/).filter(w=>w.length>3&&!/^(confira|conferir|quero|quais|sobre|deste|desta|esse|essa|para|como|todos|todas|acima|abaixo|mais|menos|veja|audite|auditar)$/.test(w)))],bate=x=>pal.filter(w=>semAc(x).includes(w)).length;
 const F=[...DEC.filter(vejo).map(d=>['Tarefa',assunto(dono(d.id))?.n||'',d.t+(d.v?' ('+d.v+')':''),d.q+'. '+d.w,EST[est(d)][0]]),...AVS.map(x=>['Aviso',assunto(x.as).n,x.t,'Hoje às '+x.h,'']),...AVI.map(x=>['A Jana notou','',x[0],x[1],'']),...ASS.flatMap(a=>(a.mem||[]).map(m=>['Combinado',a.n,m,'','']))];
 const A=F.map(f=>[bate(f[2]+' '+f[3]+' '+f[1]),f]).filter(x=>x[0]).sort((a,b)=>b[0]-a[0]).slice(0,6);
 return '<div class="pq"><p><strong>Conferência: '+esc(p)+'</strong></p><p class="dim">Procurei por '+(pal.length?pal.map(w=>'"'+esc(w)+'"').join(', '):'nenhuma palavra que eu pudesse usar')+' em '+pl(F.length,'registro','registros')+': tarefas, avisos, o que eu notei e o que combinamos.</p>'+(A.length?'<p>Achei '+pl(A.length,'registro','registros')+':</p><ul>'+A.map(([n,f])=>'<li><strong>'+esc(f[2])+'</strong>'+(f[3]?' — '+esc(f[3]):'')+' <span class="dim">'+[f[0],f[1],f[4]].filter(Boolean).join(' · ')+'</span></li>').join('')+'</ul>':'<p>Não achei nada com essas palavras. Diga de outro jeito ou o módulo onde devo olhar.</p>')+'</div>';};
const RAMO=new Set(ASS.filter(a=>a.d?.some(i=>DEC[i].u)).map(a=>a.k));
const assunto=k=>ASS.find(a=>a.k===k),dono=i=>ASS.find(a=>a.d?.includes(+i))?.k,aqui=i=>as==='tudo'||dono(i)===as;
const CHAT=HIST.flatMap((h,i)=>[{eu:h[1],as:'h'+i},{j:h[2],as:'h'+i}]),CHEGOU=[],ABER=new Set(['faz','pla']);let PLANO='basica',PROCMP=0;
const LADO=[['tarefas','Tarefas','M4 6l1.5 1.5L8 5M4 13l1.5 1.5L8 12M12 6h8M12 13h8M4 19h16'],['prontos','Artefatos','M7 3h8l4 4v14H7zM11 12h5M11 16h5'],['ajustes','Ajustes','M4 7h10M18 7h2M4 17h2M10 17h10M14 7a2 2 0 1 0 4 0a2 2 0 1 0-4 0M6 17a2 2 0 1 0 4 0a2 2 0 1 0-4 0']],IM='M4 4v16h16M8 15l4-5 3 3 5-7';
const abertas=()=>DEC.filter(d=>d.s==='aberta'&&vejo(d)).sort((a,b)=>(b.u||0)-(a.u||0)||b.h-a.h||a.id-b.id);
const fila=()=>abertas().filter(d=>aqui(d.id));
/* a mensagem entra no assunto da decisão; sem decisão, no assunto aberto */
const txt=h=>new DOMParser().parseFromString(String(h||''),'text/html').body.textContent.trim();
/* resposta de chamado é um assunto da lista, não um aviso flutuante ([W] 2026-12-30). Lê window.CHAMADOS, a mesma lista do botão Reclamar ou sugerir; abrir o assunto marca como lida nos dois */
const chamadoDe=a=>window.CHAMADOS?.lista.find(x=>x.id===a.ch);
let a0=0;const chamados=()=>{const C=window.CHAMADOS;if(!C)return;C.lista.filter(x=>x.autor===C.EU&&(x.status==='closed'?x.resposta&&!x.lida:x.aguardando)).forEach(x=>{const k='ch'+x.id,perg=x.status!=='closed',r=perg?x.conversa?.filter(c=>c.eq).pop()?.t||'A equipe precisa de uma informação sua.':x.resposta;let a=ASS.find(y=>y.k===k);if(a&&a.r===r)return;
 if(!a){ASS.push(a={k,ch:x.id,h:1,dia:'Hoje',o:a0?++vez:700});CHAT.push({eu:x.texto,as:k});}a.r=r;a.n=perg?'A equipe tem uma pergunta sobre o chamado '+x.id:'Seu chamado '+x.id+' foi respondido';
 CHAT.filter(c=>c.as===k).forEach(c=>delete c.op);CHAT.push({j:'<p><b>'+(perg?'Pergunta':'Resposta')+' da equipe:</b> '+esc(r)+'</p>',as:k,op:[[perg?'Responder':'Ainda não resolveu','rel|'+x.id]]});});};
const chamadoLido=a=>{const x=a.ch&&chamadoDe(a);if(x&&x.status==='closed'&&!x.lida)window.CHAMADOS.lista=window.CHAMADOS.lista.map(y=>y.id===x.id?{...y,lida:true}:y);};
const fala=(...m)=>{CHAT.push(...CHEGOU.splice(0));aviso=false;m.forEach(c=>{c.vis=VIS;c.as=c.as||dono(c.ap??(c.ids?.length===1?c.ids[0]:-1))||as;const B=assunto(c.as);if(B&&!B.h&&!B.av&&B.k!=='tudo'){B.ult=1e6+CHAT.length+m.indexOf(c);B.dia='Hoje';B.nv=1;B.up=curto(c.eu||(c.ids?DEC[c.ids[0]].c:txt(c.j)),19);B.nl=c.as!==as&&!c.eu?1:0;}});CHAT.push(...m);const A=assunto(as),u=m.find(c=>c.eu&&c.as===as);if(A.nova&&u){A.n=u.eu;A.nova=0;}};
const diz=t=>{$('#live').textContent=t;};
const emReg=()=>!!pn&&/^(tela|doc)/.test(sub||'');
const lados=()=>LADO.filter(l=>!(souEq()&&l[0]==='prontos'));
const topo=()=>{const n=conta('tarefas');$('#nsb').textContent=n;$('#nsb').hidden=!n;$('#cam').textContent=as==='tudo'?'':assunto(as).n;lista();
 $('#abre').innerHTML=lados().map(([k,l,i])=>\`<button id="ab-\${k}" data-pn="\${k}" aria-expanded="\${pn===k&&!emReg()}" aria-controls="lado" aria-label="\${l}\${conta(k)?', '+conta(k)+(k==='tarefas'?' esperando você':' para ver'):''}" title="\${l}\${AT[k]?' ('+AT[k]+')':''}"\${AT[k]?\` aria-keyshortcuts="\${AT[k]}"\`:''}>\${ic(i)}<span>\${l}</span>\${conta(k)?\`<b aria-hidden="true">\${conta(k)}</b>\`:''}</button>\`).join('')+\`<button id="ab-menu" data-pn="menu" aria-expanded="\${!!pn}" aria-controls="lado" aria-label="Abrir o resto\${n?\`, \${n} esperando você\`:''}" title="Mais">\${ic('M4 7h16M4 12h16M4 17h16')}\${n?\`<b aria-hidden="true">\${n}</b>\`:''}</button>\`+(AB().length&&!pn?\`<button id="ab-tela" data-a="tela" aria-controls="lado" aria-label="Voltar à tela. Abertas: \${AB().length}" title="Tela">\${ic('M4 5h16v14H4zM4 9h16')}<span>Tela</span></button>\`:'');};
const AT={tarefas:'Alt+Shift+T',ajustes:'Alt+Shift+A'};
const conta=k=>k==='tarefas'?abertas().length+(VIS?falta(VIS).length:0):k==='prontos'?DOCS.filter(d=>d.nv).length:0;
const volteFoco=k=>[$('#ab-'+k),$('#ab-menu'),$('#q')].find(x=>x?.offsetParent)?.focus({preventScroll:true});

/* ---- conversas: nova, busca, assuntos e anteriores ---- */
/* a lista só fecha no botão ([W] 2026-12-30: "pode manter aberto, só fecha se clicar no botão de novo"). Fica ao lado da conversa; só passa por cima quando há painel aberto e não cabem os três. No celular ela toma a tela, então escolher um assunto mostra a conversa */
const sobrepoe=()=>larg()<(pn?1000:680),largLista=()=>Math.max(200,Math.min(LW,larg()-420));
const lista=()=>{const e=$('#hs');e.hidden=!hAb;e.classList.toggle('sob',sobrepoe());$('#abh').setAttribute('aria-expanded',hAb);$('.corpo').style.setProperty('--hs',hAb&&!sobrepoe()?largLista()+'px':'0px');if(sobrepoe())e.style.removeProperty('--lw');else e.style.setProperty('--lw',largLista()+'px');$('#sp').hidden=!hAb||sobrepoe();if(!hAb)return;
 if(!$('#hl'))e.innerHTML=\`<div class="lb"><div class="pb">\${ic('M11 4a7 7 0 1 0 0 14a7 7 0 0 0 0-14M20 20l-4-4')}<input type="search" id="bh" autocomplete="off"><span id="hf"></span></div><button class="fb" data-a="novo" aria-haspopup="menu" aria-label="Novo" title="Novo">\${ic(MAIS)}</button><div id="hm"></div></div><div id="hn"></div><div class="hl" id="hl"></div>\`;
 const q=bus.trim().toLowerCase(),tem=a=>!q||(a.n+' '+CHAT.filter(c=>c.as===a.k).map(c=>(c.eu||'')+' '+(c.j||'')).join(' ')).toLowerCase().includes(q);
 const it=a=>{const n=a.av?AVS.filter(x=>!x.l).length:a.d?abertas().filter(d=>a.d.includes(d.id)).length:0;return \`<button class="hi" data-as="\${a.k}" title="\${esc(a.n)}"\${a.k===as?' aria-current="true"':''}><span class="mi">\${ic(a.h?BAL:MI[a.k]||MI._)}</span><span>\${esc(a.h?curto(a.n,24):a.n)}</span>\${n?\`<b\${a.av?' class="nv"':''} aria-label="\${a.av?pl(n,'mensagem não lida','mensagens não lidas'):pl(n,'tarefa espera','tarefas esperam')+' você'}">\${n}</b>\`:''}</button>\`;};
 const l=ASS.filter(a=>!a.nova&&(!a.h||tem(a))&&(!VIS||a.k==='tudo'||a.d?.some(i=>vejo(DEC[i]))));
 /* prioridade por ícone: triângulo vermelho = urgente · relógio amarelo = precisa de você hoje · nada = só para saber */
 const pri=(u,h)=>u?'<span class="pi u" title="Urgente">'+ic('M12 4l9 16H3zM12 10v4M12 17v.1')+'</span>':h?'<span class="pi h" title="Precisa de você hoje">'+ic(REL)+'</span>':'<span class="pi"></span>';
 /* lista de assuntos ([W] 2026-12-30): uma linha por assunto — ícone do módulo · assunto em uma linha · importância · estado (cor e forma).
    Para agrupar, o filtro em popup, que também serve de legenda dos estados */
 const marca=e=>'<span class="es '+e+'" title="'+EST[e][0]+'">'+ic(EST[e][1])+'</span>';
 const linha=x=>'<button class="hi ln e-'+x.e+'" '+x.at+(x.on?' aria-current="true"':'')+' title="'+esc(x.mod+': '+x.tit)+' · '+EST[x.e][0]+'"><span class="mi">'+ic(x.ico)+'</span><span class="nm"><span class="so-leitor">'+esc(x.mod)+': </span>'+esc(x.lg||x.tit)+'<span class="so-leitor">'+(x.u?', urgente':x.h?', precisa de você hoje':'')+', '+EST[x.e][0]+'</span></span>'+(x.e==='conc'||x.e==='adi'?'<span class="pi"></span>':pri(x.u,x.h))+marca(x.e)+'</button>';
 const R=[],LUPA='M11 4a7 7 0 1 0 0 14a7 7 0 0 0 0-14M20 20l-4-4';
 if(VIS)falta(VIS).forEach((x,i)=>R.push({dia:'Hoje',o:900-i,k:'prod',mod:'Produção',ico:MI.prod,c:curto(x.t,20),tit:x.t+(x.c?' · '+x.c:''),lg:x.t,u:x.dia===-1,h:x.pz==='Entrega hoje',e:'esp',at:'data-sub="trab|'+TR.indexOf(x)+'"'}));
 if(!VIS)PED.forEach((x,i)=>R.push({dia:'Hoje',o:naVez(x),k:'ped',mod:'Conferência',ico:LUPA,c:curto(x.t,20),tit:x.t,e:x.es,at:'data-ped="'+i+'"'}));
 if(!VIS)TAR.forEach((x,i)=>R.push({dia:'Hoje',o:naVez(x),k:'jana',mod:'Tarefa da Jana',ico:'M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM18 15l.8 2.2L21 18l-2.2.8L18 21l-.8-2.2L15 18l2.2-.8z',c:x.c||curto(x.t,20),lg:x.t,tit:x.t+' · '+x.p,e:x.meu?'esp':x.off||pausa?'adi':'trab',at:'data-sub="tarefa|'+i+'"'}));
 l.forEach(a=>{if(a.k==='tudo'||a.av)return;
  if(a.ch){const x=chamadoDe(a);R.push({dia:a.dia,o:a.o,k:'cham',cv:1,mod:'Chamados',ico:MI.cham,c:curto(a.n,20),tit:a.n,e:x&&x.status!=='closed'&&x.aguardando?'esp':x&&!x.lida&&x.status==='closed'?'nova':'conc',at:'data-as="'+a.k+'"',on:a.k===as});return;}
  if(a.h){R.push({dia:a.dia,o:naVez(a),k:'conv',mod:'Conversa',ico:BAL,c:curto(a.n,20),tit:a.n,e:'conc',at:'data-as="'+a.k+'"',on:a.k===as});return;}
  const b={dia:a.dia||'Hoje',k:a.k,mod:a.n,ico:MI[a.k]||MI._},o=a.ult??0;
  DEC.filter(d=>a.d?.includes(d.id)&&vejo(d)).forEach(d=>R.push({...b,dia:chega(d)<0?'Ontem':'Hoje',o:chega(d),c:d.c||curto(d.t,20),tit:d.t,u:d.u,h:d.h,e:est(d),at:'data-tr="'+a.k+'|'+d.id+'"',on:as===a.k&&d.id===atual}));
  AVS.filter(x=>x.as===a.k).forEach(x=>R.push({...b,dia:'Hoje',o:minutos(x.h),c:x.c||curto(x.t,20),tit:x.t,e:x.l?'conc':'nova',at:'data-as="'+a.k+'"'}));
  if(a.nv&&!a.d?.length)R.push({...b,o:o+1,c:a.up||a.n,tit:a.up||a.n,e:a.nl?'nova':'conc',at:'data-as="'+a.k+'"',on:a.k===as});});
 const mods=[...new Map(R.filter(x=>x.k!=='conv').map(x=>[x.k,x])).values()];if(FIL&&!R.some(x=>x.k===FIL))FIL='';
 const FUNIL='M4 5h16l-6 7v6l-4 2v-8z',fa=FIL==='conv'?{mod:'Conversas',ico:BAL}:mods.find(x=>x.k===FIL),rot=[FES&&EST[FES][0],fa&&fa.mod].filter(Boolean).join(' · ')||'Tudo';
 const op=(k,mod,ico,n)=>'<button class="fo" role="menuitemradio" aria-checked="'+(FIL===k)+'" data-a="fil" data-k="'+k+'">'+ic(ico)+'<span>'+esc(mod)+'</span><small>'+n+'</small></button>';
 const qual=fa||FES?rot:'';$('#bh').placeholder=qual?'Procurar em '+qual:'Procurar';$('#bh').setAttribute('aria-label',qual?'Procurar em '+qual:'Procurar conversas');
 $('#hf').innerHTML='<button class="fb'+(qual?' on':'')+'" data-a="filab" aria-haspopup="menu" aria-expanded="'+(FAB==='f')+'" aria-label="Filtrar'+(qual?': '+esc(qual):'')+'" title="'+(qual?'Filtro: '+esc(qual):'Filtrar por estado ou módulo')+'">'+(FES?marca(FES):ic(fa?fa.ico:FUNIL))+'</button>';
 $('[data-a=novo]').setAttribute('aria-expanded',FAB==='n');
 $('#hm').innerHTML=FAB==='n'?'<div class="fp" role="menu" aria-label="Novo"><button class="fo" role="menuitem" data-a="novac">'+ic(BAL)+'<span>Nova conversa</span></button><button class="fo" role="menuitem" data-a="novoas">'+ic(LUPA)+'<span>Pedir uma conferência</span></button></div>':FAB==='f'?'<div class="fp" role="menu" aria-label="Filtrar">'+(FIL||FES?'<button class="fo" data-a="limpa">'+ic(X)+'<span>Mostrar tudo</span><small>'+R.length+'</small></button>':'')+'<p class="fh">Estado</p>'+Object.keys(EST).map(e=>'<button class="fo" role="menuitemradio" aria-checked="'+(FES===e)+'" data-a="fes" data-k="'+e+'">'+marca(e)+'<span>'+EST[e][0]+'</span><small>'+R.filter(y=>y.e===e).length+'</small></button>').join('')+'<p class="fh">Módulo</p>'+mods.map(x=>op(x.k,x.mod,x.ico,R.filter(y=>y.k===x.k).length)).join('')+op('conv','Conversas',BAL,R.filter(y=>y.k==='conv').length)+'</div>':'';
 const pede=novoAs?'<form id="fa"><input class="cp" id="fa-t" maxlength="80" autocomplete="off" aria-label="O que a Jana deve conferir?" placeholder="O que a Jana deve conferir?"></form>':'';if(!novoAs!==!$('#fa'))$('#hn').innerHTML=pede;
 const V=R.filter(x=>(!FIL||x.k===FIL)&&(!FES||x.e===FES)&&(!q||x.k==='conv'||x.cv||(x.mod+' '+x.tit+' '+x.c).toLowerCase().includes(q))),dias={};
 ['Hoje','Ontem'].forEach(d=>dias[d]=[]);V.forEach(x=>(dias[x.dia]??=[]).push(x));
 const corpo=Object.entries(dias).filter(([d,x])=>x.length).map(([d,x])=>'<p class="gh">'+d+'</p>'+x.sort((a,b)=>b.o-a.o).map(linha).join('')).join('');
 $('#hl').innerHTML=(corpo||'<p class="gh">Nada encontrado.</p>');
 /* título inteiro na linha; o que não cabe some em degradê na borda, como na barra de sessões do Code ([W] 2026-12-30: "degrade"). Alargar a lista pelo divisor mostra mais texto */
 $$('#hl .ln .nm').forEach(n=>n.classList.toggle('dg',n.scrollWidth>n.clientWidth+1));};
const abreHist=v=>{hAb=v;novoAs=false;if(v&&pn&&cobre()){pn='';sub=null;painel();}topo();try{if(!cobre())localStorage.setItem('jana.conversas',v?'1':'')}catch{}v?$('#bh').focus({preventScroll:true}):volteFoco('menu');};

/* ---- conversa ---- */
const mini=d=>\`<svg viewBox="0 0 96 54" aria-hidden="true"><rect width="96" height="54" fill="var(--bg-2)"/><rect x="18" y="8" width="60" height="60" fill="var(--surface)" stroke="var(--border)"/><path d="M25 17h26" stroke="var(--accent)" stroke-width="4"/>\${d.l?'<path d="M25 27h46M25 36h46M25 45h46M41 27v30M56 27v30" stroke="var(--border)" stroke-width="1.6"/>':'<path d="M25 27h46M25 34h42M25 41h46M25 48h30" stroke="var(--border)" stroke-width="2.6"/>'}</svg>\`;
const NOTA=\`<svg class="nota" viewBox="0 0 120 76" role="img" aria-label="Foto de uma nota"><rect width="120" height="76" rx="6" fill="var(--border)"/><path d="M34 8h52v68H34z" fill="#fff"/><path d="M42 18h28" stroke="#333" stroke-width="4"/><path d="M42 29h36M42 37h36M42 45h24" stroke="#999" stroke-width="2"/><path d="M58 60h20" stroke="#333" stroke-width="4"/></svg>\`;
const miniTela=\`<svg viewBox="0 0 96 54" aria-hidden="true"><rect width="96" height="54" fill="var(--surface)"/><rect width="17" height="54" fill="var(--sb-bg)"/><path d="M24 11h24" stroke="var(--text-dim)" stroke-width="3.5"/><path d="M24 22h20M56 22h32M24 31h16M56 31h26M24 40h22M56 40h30" stroke="var(--border)" stroke-width="3"/></svg>\`;
const arq=(i,c='')=>\`<button class="arq \${c}" data-doc="\${i}"\${c?\` aria-label="Abrir \${esc(DOCS[i].t)}"\`:''}>\${mini(DOCS[i])}<span><strong>\${esc(DOCS[i].t)}</strong><small>\${DOCS[i].nv?'<b class="a">Novo</b> · ':''}\${DOCS[i].q}</small></span></button>\`;
/* a abertura é uma mensagem já mandada: não muda depois que as decisões andam */
const num=n=>['Nada','Uma','Duas','Três','Quatro','Cinco','Seis'][n]||n,H0=abertas().filter(d=>d.h).length;
const comoVe=()=>VIS?\`<div class="feito espera"><span>Você está vendo a Jana como \${EQ[VIS]} vê.</span><button class="lk" data-vis="0">Voltar para a sua</button></div>\`:'';
const manha=()=>{const h=new Date().getHours(),h0=VIS||PLANO==='pro'?abertas().filter(d=>d.h).length:H0,oi=(h<12?'Bom dia':h<18?'Boa tarde':'Boa noite')+(VIS?', '+EQ[VIS]:'')+'!';if(souEq()){const n=falta(VIS).length;return \`\${comoVe()}<div class="m"><span class="av" aria-hidden="true">J</span><div><p>\${oi} \${n?\`Hoje \${n===1?'falta um trabalho':\`faltam \${n} trabalhos\`}. Trago um de cada vez.\`:'Você não tem mais nada para hoje.'}</p></div></div>\`;}return \`\${comoVe()}<p class="hora">Hoje às 6h</p><div class="m"><span class="av" aria-hidden="true">J</span><div><p>\${oi} \${h0>1?\`\${num(h0)} coisas precisam de você hoje. Trago uma de cada vez.\`:h0?'Uma coisa precisa de você hoje.':'Nada precisa de você hoje.'}</p>\${VIS?\`<p class="dim">Você responde por \${juntar(areasDe(VIS)).toLowerCase()}. Avisei no seu WhatsApp às 6h.</p>\`:''}<details class="resumo"\${VIS?' hidden':''}><summary>Resumo da manhã</summary><p>Ontem: 3 orçamentos aprovados e 2 cobranças pagas. Hoje: o adesivo da Clínica Sorriso atrasa para amanhã, e a instalação na Prefeitura e a entrega no Studio Fit usam o mesmo carro às 14h.</p></details>\${TTS?\`<button class="lk" data-a="ler">\${falando?'Parar':'Ouvir'}</button>\`:''}</div></div>\`;};
const diz1=(t,b='',c='')=>\`<div class="m \${c}"><span class="av" aria-hidden="true">J</span><div><p>\${t}</p>\${b?\`<div class="bt">\${b}</div>\`:''}</div></div>\`;
const cartao=()=>{if(souEq())return cartaoT();const l=fila(),hj=l.filter(d=>d.h).length;if(assunto(as)?.av)return '';if(!l.length)return \`<div class="feito">\${CHECK}<span>\${as==='tudo'?'Tudo decidido. Aviso quando surgir algo.':'Nada esperando você neste canal.'}</span></div>\`;
 if(as==='tudo'&&!hj&&!segue){const ch=AG.findIndex(a=>a[3]);return ch>=0?diz1('Só falta o carro das 14h: a instalação na Prefeitura e a entrega no Studio Fit usam o mesmo.',\`<button class="btn p" data-ag="\${ch}">Passar a entrega para 16h</button>\`):diz1(\`O que era para hoje está resolvido. \${l.length>1?\`Tenho mais \${l.length} decisões desta semana\`:'Tenho mais uma decisão desta semana'}, sem pressa.\`,'<button class="btn" data-a="segue">Ver agora</button>');}
 if(!l.includes(DEC[atual])){atual=l[0].id;modo='';}
 const d=DEC[atual],novo=visto!==atual,falta=(hj||l.length)-1;
 if(recolhe)return \`<div class="feito espera"><span>Espera você: \${d.t}</span><button class="btn m1" data-a="voltadec">Voltar à decisão</button></div>\`;
 visto=atual;
 const quem=d.dest?\`\${d.pre} <select data-dest aria-label="Quem recebe">\${d.dest.map((x,i)=>\`<option value="\${i}"\${i===d.dx?' selected':''}>\${x}</option>\`).join('')}</select>\`:d.para;
 const esc1=(p,b)=>\`<p class="dim">\${p}</p><div class="bt">\${b}<button class="btn q" data-a="voltar">Voltar</button></div>\`,op=(k,x)=>\`<button class="btn" data-\${k}="\${x}">\${x}</button>\`;
 return \`<div class="m"><span class="av" aria-hidden="true">J</span><article class="card\${novo?' novo':''}\${d.u?' urg':''}" aria-labelledby="ct">
 <div class="tit"><h2 id="ct" tabindex="-1">\${d.t}</h2>\${d.v?\`<b>\${d.v}</b>\`:''}</div>\${!VIS&&comQuem(d)?\`<p class="dim"><small>\${d.meu?\`Estava com \${EQ[comQuem(d)]}. Você pegou para decidir.\`:\`Estava com \${EQ[comQuem(d)]}, que não respondeu desde ontem. Voltou para você.\`}</small></p>\`:''}<p>\${d.u?'<b class="hj">Urgente.</b> ':''}<span class="\${d.h?'hj':''}">\${d.q}.</span> \${d.w} <button class="lk" data-det="\${d.id}" aria-expanded="\${pn==='tarefas'&&sub==='dec|'+d.id}" aria-controls="lado">Ver detalhes</button></p>
 \${d.m?\`<div class="msg"><div class="quem">\${quem}</div>\${modo==='editar'?\`<textarea id="txt" rows="3" aria-label="Texto que vai ser usado">\${esc(d.m)}</textarea>\`:\`<p>\${esc(d.m)}</p>\`}</div>\`:''}
 \${modo==='nao'?esc1('Por que não? Assim eu aprendo.',(d.k==='cham'?['Não precisa mais','Não é assim que deve funcionar','Agora não']:['Já resolvi','Não é a hora','Não faça mais isso']).map(x=>op('nao',x)).join('')):modo==='ajuste'?\`<label class="dim" for="aj">O que falta ajustar?</label><textarea id="aj" rows="3"></textarea><div class="bt"><button class="btn p" data-a="ajsim">Pedir ajuste</button><button class="btn q" data-a="voltar">Voltar</button></div>\`:modo==='depois'?esc1('Quando trago de volta?',op('dp','Daqui a uma semana')+'<button class="btn q" data-a="nao">Não fazer</button>')
 :\`<div class="bt"><button class="btn p" data-a="sim" aria-keyshortcuts="Control+Enter">Sim, \${min(d.a)}</button>\${d.k==='cham'?\`<button class="btn" data-a="\${d.eq?'depois':'ajuste'}">\${d.eq?'Depois':'Pedir ajuste'}</button><button class="btn" data-a="nao">Recusar</button></div>\`:\`\${d.m?\`<button class="btn" data-a="editar">\${modo==='editar'?'Salvar texto':'Editar'}</button>\`:''}<button class="btn" data-a="depois">Depois</button></div>\`}\`}
 \${falta>0&&!modo?\`<p class="dim"><small>Depois desta, \${falta>1?'faltam':'falta'} \${falta}\${hj?' para hoje':''}.</small></p>\`:''}</article></div>\`;};
const registro=c=>{const t=c.ids.length>1?c.ids.length+' mensagens':DEC[c.ids[0]].t,k=DEC[c.ids[0]].k;
 const [i,x,b]=c.aj?[RELOGIO,\`Pedi ajuste: \${t}. Volta aqui quando ficar pronto\`,1]:c.x?[NADA,'Não vou fazer: '+t,1]:c.dp?[RELOGIO,\`\${t}: volta \${c.dp[0].toLowerCase()+c.dp.slice(1)}\`,1]:c.s==='indo'?[RELOGIO,\`\${t}: sai em alguns segundos\`,1]:c.s==='erro'?[ALERTA,\`\${t}: este número não tem WhatsApp\`,2]:[CHECK,c.ids.length>1?\`\${t} enviadas às \${c.h}\`:\`\${t}: \${FEITO[k]} às \${c.h}\`,k==='preco'?1:0];
 return \`<div class="feito" data-log="\${c.n}">\${i}<span>\${x}</span>\${b===2?\`<button class="lk" data-outro="\${c.n}">Usar outro contato</button>\`:b?\`<button class="lk" data-desfaz="\${c.n}">Desfazer</button>\`:'<span></span>'}</div>\`;};
const bolha=c=>c.ids?registro(c):c.eu?\`<div class="m eu"><div>\${as==='tudo'&&c.as!=='tudo'?\`<button class="lk de" data-as="\${c.as}">\${esc(assunto(c.as)?.n||'')}</button>\`:''}\${c.foto?NOTA:''}\${esc(c.eu)}</div></div>\`:\`<div class="m"><span class="av" aria-hidden="true">J</span><div><div class="fl">\${c.j}</div>\${c.op?\`<div class="bt">\${c.op.map(([l,k],i)=>\`<button class="btn\${i?' q':''} m1" data-op="\${k}">\${l}</button>\`).join('')}</div>\`:''}\${/* aviso Terminei: Abrir o arquivo leva a Artefatos numa aba (UC-JUNICA-68, produção #12663) */c.doc!==undefined?(c.fim?\`<div class="bt"><button class="btn m1" data-doc="\${c.doc}" aria-label="Abrir \${esc(DOCS[c.doc].t)} em Artefatos">Abrir o arquivo</button></div>\`:arq(c.doc)):''}\${c.ir?\`<button class="lk" data-pn="\${c.ir}" data-fica="1">\${c.il}</button>\`:''}</div></div>\`;
const sobre=A=>{if(A.av)return avisosVista();if(A.h)return A.nova?'<div class="manha"><h2>O que vamos resolver?</h2><p class="dim">Esta conversa começa do zero. O que você já combinou comigo continua valendo.</p></div>':\`<p class="hora">\${A.dia}</p>\`;const n=fila().length,u=HIST[A.u];return \`<div class="manha"><div class="mt"><h2>\${esc(A.n)}</h2>\${A.meu?\`<button class="lk" data-a="tiraas">Apagar canal</button>\`:''}</div>
 <p>\${n?\`\${pl(n,'tarefa espera','tarefas esperam')} você neste canal.\`:A.meu&&!A.mem.length?'Canal novo. O que você disser aqui fica guardado só aqui.':'Nada esperando você neste canal.'}</p>
 \${A.mem.length?\`<div><p class="gp">O que combinamos aqui</p>\${A.mem.map((m,i)=>\`<div class="row"><span>\${esc(m)}</span><button class="lk" data-asm="\${i}" aria-label="Esquecer: \${esc(m)}">Esquecer</button></div>\`).join('')}</div>\`:''}
 \${u?\`<p class="dim">Última conversa, \${u[0].toLowerCase()}: “\${u[1]}” \${u[2]} <button class="lk" data-as="h\${A.u}">Abrir conversa</button></p>\`:''}<p class="dim">Para guardar algo neste canal, diga "lembre que…".</p></div>\`;};
const trocar=k=>{as=assunto(k)?k:'tudo';chamadoLido(assunto(as));assunto(as).nl=0;AVS.forEach(x=>{if(x.as===as)x.l=1;});novoAs=false;modo='';{const x=AB().find(y=>y.ch===ON_DE[as]);if(x){pn=x.pn;sub=x.sub;}else if(/^(dec|tela|doc)/.test(sub||''))sub=null;}praConversa();tudo();const b=$('#hs [aria-current]');(hAb&&b?b:$('#q')).focus({preventScroll:true});b?.scrollIntoView({block:'nearest'});const t=$('#th');t.scrollTop=0;};
const FAZ=[['Mandar foto de nota','Ela lê e prepara o lançamento','M4 7h4l2-3h4l2 3h4v12H4zM12 16a3.5 3.5 0 1 0 0-7a3.5 3.5 0 0 0 0 7','foto'],['Fazer um orçamento','Banner, adesivo, cartão','M6 3h9l4 4v14H6zM9 12h7M9 16h7','q:Faça um orçamento de banner 3 x 1 m'],['Fazer um relatório','Vendas, caixa, atrasos','M4 4v16h16M9 16v-4M13 16V9M17 16V6','q:Faça um relatório das vendas do mês'],['Criar um lembrete','Uma vez ou todo mês',REL,'t:Me lembre de '],['Criar uma regra','O que ela faz sem perguntar','M5 12l5 5 9-10','t:Pode cobrar até 500 sem me perguntar'],['Pedir uma tarefa','Levantar, comparar, preparar','M4 6h16M4 12h16M4 18h10','tarefa']];
/* dica dentro do campo ([W] 2026-12-30: "as dicas pode ficar aqui no tab, como no claude"): uma por vez, em texto apagado; Tab ou o botão Tab preenche sem enviar. Só até a pessoa falar naquele assunto. Finanças fica sem dica, a pedido dele */
const dica=()=>{const A=assunto(as);if(FORA||CHAT.some(c=>c.eu&&(c.vis||0)===VIS&&(as==='tudo'?!assunto(c.as)?.h:c.as===as)))return '';return souEq()?'O que eu faço agora?':VIS&&as==='tudo'?'Quem está devendo?':as==='tudo'||A.nova?'Como está o caixa da semana?':A.dica||'';};
const usaDica=()=>{const q=$('#q'),x=dica();if(!x||q.value)return false;q.value=rasc=x;q.focus({preventScroll:true});q.setSelectionRange(x.length,x.length);return true;};
const conversa=(foco,resp)=>{const n=fila().length,y=$('#th')?.scrollTop||0,ms=CHAT.filter(c=>(c.vis||0)===VIS&&(as==='tudo'?!assunto(c.as)?.h&&!assunto(c.as)?.av:c.as===as)),A=assunto(as);
 $('#chat').innerHTML=\`<div class="thread\${n?' com-cartao':''}" id="th"><div class="in">\${as==='tudo'?manha():sobre(A)}\${pausa?\`<div class="feito">\${NADA}<span>Estou em pausa: respondo, mas não faço nada sozinha.</span><button class="lk" data-a="acordar">Voltar a trabalhar</button></div>\`:''}\${ms.map(bolha).join('')}\${A.h?'':cartao()}\${CHEGOU.filter(c=>(c.vis||0)===VIS&&(as==='tudo'?!assunto(c.as)?.h&&!assunto(c.as)?.av:c.as===as)).map(bolha).join('')}</div></div>
 <div class="comp">\${CHEGOU.length&&aviso?\`<button class="btn m1 chegou" data-a="chegou">Terminei uma tarefa. Ver</button>\`:''}\${menu?\`<div class="faz" id="faz" role="group" aria-label="O que você quer fazer?">\${(souEq()?FAZEQ:FAZ).map(([a,b,i,k])=>\`<button data-faz="\${k}">\${ic(i)}<strong>\${a}</strong><small>\${b}</small></button>\`).join('')}</div>\`:''}<div class="in">
 <form id="f" class="campo"><button type="button" data-a="mais" aria-label="O que você quer fazer?" aria-expanded="\${menu}">\${ic(MAIS)}</button><input type="text" id="q" autocomplete="off" aria-label="Escreva para a Jana" placeholder="\${FORA?'A Jana não está respondendo agora':esc(dica())||'Pergunte ou peça algo'}" value="\${esc(rasc)}"\${FORA?' disabled':''}\${dica()?' aria-describedby="dq"':''}>\${dica()?\`<button type="button" class="dt" data-a="dica" tabindex="-1" aria-label="Usar a sugestão: \${esc(dica())}" title="Usar a sugestão"><span class="tc">Tab</span><span class="tq">Usar</span></button><span class="so-leitor" id="dq">Sugestão: \${esc(dica())} Aperte Tab para usar.</span>\`:''}\${DIT?\`<button type="button" data-a="ouvir" class="\${ouv==='idle'?'':'on'}" aria-label="\${ouv==='idle'?'Falar':'Parar de ouvir'}" title="Falar com a Jana">\${ic('M12 3a3 3 0 0 1 3 3v5a3 3 0 0 1-6 0V6a3 3 0 0 1 3-3M6 11a6 6 0 0 0 12 0M12 17v4')}</button>\`:''}<button class="ir" aria-label="Enviar"\${FORA?' disabled':''}>\${ic(SOBE)}</button></form><p class="pe\${avisoVoz||ouv!=='idle'?' voz':''}" role="status">\${ouv==='starting'?'Abrindo o microfone…':ouv!=='idle'?'Ouvindo. Quando você parar de falar, eu respondo.':avisoVoz||'A Jana é uma IA e pode errar. Confira antes de aprovar.'}</p></div></div>\`;
 const th=$('#th');if(!foco){th.scrollTop=y;return;}
 const c=$('.card')?.parentNode||th.querySelector('.in').lastElementChild,e=$$('.m.eu').pop();
 if(resp){const u=e||$$('.m').pop();th.scrollTop=u?u.offsetTop-12:0;}
 else{th.scrollTop=c.offsetHeight>th.clientHeight-80?c.offsetTop-12:c.offsetTop+c.offsetHeight-th.clientHeight+20;$('#ct')?.focus({preventScroll:true});}};

/* ---- painel ao lado ---- */
const pct=x=>Math.max(8,Math.round(x.d.filter(p=>p[0]===1).length/x.d.length*100));
const passos=d=>\`<ul class="passos">\${d.map(([s,t])=>\`<li class="\${s===1?'':s===2?'agora':'dim'}"><span>\${s===1?'✓':s===2?'→':'·'}</span>\${esc(t)}</li>\`).join('')}</ul>\`;
const manda=(id,ph,rot,i=SOBE)=>\`<form id="\${id}" class="campo"><input type="text" id="\${id}-t" autocomplete="off" aria-label="\${rot}" placeholder="\${ph}"><button aria-label="\${rot}">\${ic(i)}</button></form>\`;
const dec=d=>\`<button class="t" data-ir="\${d.id}" aria-current="\${d.id===atual}">\${anel('w',d.h?75:40)}<strong>\${d.t}</strong><span>\${d.v}</span><small><b class="\${d.u?'ruim':'w'}">\${d.u?'Urgente':d.h?'Para hoje':'Esta semana'}</b> · \${d.q}</small></button>\`;
const cmp=()=>{const L=[['Conversa com os dados do seu negócio',1],['Resumo da manhã e decisões do dia',1],['Metas e caixa da semana',1],['Escreve e manda cobrança, lembrete e recado',0],['Trabalhos longos (100 por mês)',0],['Equipe usando, cada um com sua permissão',0]],m=v=>v?'<strong style="color:var(--accent-tx)">Sim</strong>':'<span class="dim">Não</span>';
  return \`<p>No seu plano a Jana conversa, resume o dia e traz as decisões. No Pro ela também faz o trabalho por você.</p><div class="rola"><table><thead><tr><th scope="col"><span class="so-leitor">O que ela faz</span></th><th scope="col">No seu plano</th><th scope="col">Jana Pro</th></tr></thead><tbody>\${L.map(l=>\`<tr><td>\${l[0]}</td><td>\${m(l[1])}</td><td>\${m(1)}</td></tr>\`).join('')}</tbody></table></div>
  <div class="num3"><span><small>Por mês</small><b>Do seu pacote</b></span><span><small>Para</small><b>a empresa toda</b></span><span><small>Respostas da IA</small><b>1.000</b></span></div>
  <p class="dim">Seus dados ficam só na sua empresa. Ela nunca manda nada sem o seu sim.</p>
  <div class="bt"><button class="btn q m1" data-a="procmp">Agora não</button></div>\`;};
const P={
 /* celular: tudo o que no computador fica na barra */
 menu(){const n=conta('tarefas'),nv=conta('prontos'),it=(p,t,q,a)=>\`<button class="t" \${a}>\${ic(p,'an a')}<strong>\${t}</strong><span></span><small>\${q}</small></button>\`;return ['Jana',\`<div>\${lados().map(([k,t,i])=>it(i,t,k==='tarefas'?(n?pl(n,'tarefa espera','tarefas esperam')+' você':'Nada esperando você'):k==='prontos'?(nv?pl(nv,'arquivo novo','arquivos novos'):pl(DOCS.length,'arquivo','arquivos')):souEq()?'Avisos':'O que ela pode fazer sozinha',\`data-pn="\${k}"\`)).join('')}\${souEq()?'':it(IM,'Metas','Vendas, recebimento e entregas','data-pn="metas"')}\${it(REV,'Conversas','Anteriores e por assunto','data-a="hist"')}</div>\`];},
 tarefas(){const l=abertas(),hj=l.filter(d=>d.h),se=l.filter(d=>!d.h),eq=VIS?[]:DEC.filter(d=>d.s==='aberta'&&comQuem(d)&&!vejo(d)),cf=CONF.filter(c=>!c.r),dp=DEC.filter(d=>d.s==='depois'),ch=AG.findIndex(a=>a[3]);
  if(souEq())return ['Tarefas',\`\${comoVe()}\${listaT(VIS)}\`];
  if(VIS)return ['Tarefas',\`\${comoVe()}<div><p class="gp">Com você</p>\${l.map(dec).join('')||'<p class="dim">Nada esperando você.</p>'}</div>\${veEq()?blocoEq():''}<p class="dim">Aqui ficam só as tarefas de \${juntar(areasDe(VIS)).toLowerCase()}. O resto fica com o dono da empresa.</p>\`];
  const meu=TAR.filter(x=>x.meu),dela=TAR.filter(x=>!x.meu),linha=x=>\`<button class="t" data-sub="tarefa|\${TAR.indexOf(x)}">\${anel(x.meu?'w':x.off?'dim':'a',pct(x))}<strong>\${x.t}</strong><span></span><small><b class="\${x.off?'':'a'}">\${x.meu?'Você assumiu':x.off?'Parada':'Trabalhando'}</b> · \${x.p}</small></button>\`;
  const mais=(k,t,n,c)=>n?\`<details class="mais" data-aj="\${k}"\${ABER.has(k)?' open':''}><summary><span>\${t} (\${n})</span>\${SETA}</summary>\${c}</details>\`:'',nv=l.length+cf.length+meu.length+(ch>=0?1:0);
  return ['Tarefas',\`<div><p class="gp">Com você\${l.filter(d=>d.k==='msg').length>1?'<button class="lk" data-sub="lote">Aprovar várias</button>':''}</p>
  \${nv?'':'<p class="dim">Nada esperando você.</p>'}\${hj.map(dec).join('')}\${ch>=0?\`<button class="t" data-pn="ag">\${anel('w',75)}<strong>Dois compromissos no mesmo carro</strong><span></span><small><b class="w">Para hoje</b> · \${AG[ch][0]}</small></button>\`:''}\${meu.map(linha).join('')}
  \${cf.length?\`<button class="t" data-sub="conferir">\${anel('w',40)}<strong>Conferir \${pl(((window.MOCK&&window.MOCK.FIN_SUBNAV||[]).find(x=>x.id==='fin-conferir')||{n:cf.length}).n,'cobrança','cobranças')}</strong><span></span><small><b class="w">Esta semana</b> · Paradas até você olhar</small></button>\`:''}\${mais('sem','Mais desta semana',se.length,se.map(dec).join(''))}</div>
  \${blocoEq(eq.map(d=>\`<button class="t" data-meu="\${d.id}" aria-label="Decidir você: \${esc(d.t)}">\${anel('a',50)}<strong>\${d.t}</strong><span>\${d.v}</span><small><b class="a">Com \${EQ[comQuem(d)]}</b> · Toque para decidir você</small></button>\`).join(''))}
  <div><p class="gp">Com a Jana</p>\${dela.map(linha).join('')||'<p class="dim">Nenhuma tarefa agora. Peça uma abaixo.</p>'}\${manda('ft','Peça uma tarefa e ela começa já','Pedir uma tarefa',MAIS)}</div>
  <div>\${mais('ag','Agenda e rotinas',AG.length+ROT.length,\`\${AG.map(([h,t,q,c],i)=>\`<div class="row"><span><strong>\${h} · \${t}</strong><small\${c?' class="ruim"':''}>\${q}</small></span>\${c?\`<button class="btn m1" data-ag="\${i}">Passar para 16h</button>\`:i?'':'<button class="lk" data-doc="0">Ver os pontos</button>'}</div>\`).join('')}\${ROT.map((x,i)=>\`<div class="row"><span><strong>\${x.t}</strong><small>\${x.off?'Pausada por você':x.p}</small></span><button class="lk" data-rot="\${i}" aria-label="\${x.off?'Retomar':'Pausar'}: \${x.t}">\${x.off?'Retomar':'Pausar'}</button></div>\`).join('')}\`)}
  \${mais('avi','O que a Jana notou',AVI.length,AVI.map(([t,p])=>\`<div class="row cl"><span><strong>\${t}</strong><small>\${p}</small></span><button class="btn m1" data-faz="q:\${esc(t)}">Perguntar</button></div>\`).join(''))}
  <details class="mais" data-aj="res"\${ABER.has('res')?' open':''}><summary><span>Resultados da semana</span>\${SETA}</summary>\${[['Vencido a receber',\`\${RES.cli} clientes\`,RES.venc],['Contra as últimas 8 semanas',\`Média de \${RES.media}\`,RES.normal],['A Jana ajudou?',\`Sem a Jana: \${RES.sem[0]} de \${RES.sem[1]}\`,\`\${RES.rend[0]} de \${RES.rend[1]} renderam\`]].map(([t,p,v])=>\`<div class="row"><span><strong>\${t}</strong><small>\${p}</small></span><b>\${v}</b></div>\`).join('')}</details>
  \${mais('sug','Sugestões da Jana',SUG.length,SUG.map((s,i)=>\`<div class="row cl"><span><strong>\${s.t}</strong><small>\${s.p}</small></span><span class="bt"><button class="btn m1" data-sug="\${i}|1">Pode fazer</button><button class="btn q m1" data-sug="\${i}|0">Agora não</button></span></div>\`).join(''))}
  \${mais('dep','Você deixou para depois',dp.length,dp.map(d=>\`<button class="t" data-volta="\${d.id}">\${anel('dim',20)}<strong>\${d.t}</strong><span>\${d.v}</span><small>\${d.dp} · toque para trazer agora</small></button>\`).join(''))}</div>\`];},
 tarefa(i){const x=TAR[i];if(!x){sub=null;return P.tarefas();}return [x.t,\`<p class="dim">\${x.meu?'Está com você. Ela espera.':x.off?'Parada por você.':x.p+'.'}</p>\${x.ver?\`<div class="jan"><div class="jb"><i></i><i></i><i></i><span>\${x.ver[0]}</span></div>\${x.ver[1].map((l,j)=>{const [a,b]=l.split('|');return \`<div class="jl\${j===x.ver[1].length-1&&!x.off?' vivo':''}"><span>\${a}</span><small>\${b}</small></div>\`;}).join('')}</div>\`:''}<div><p class="gp">Etapas</p>\${passos(x.d)}</div>\${manda('fo','Oriente: inclua, tire, mude…','Orientar a Jana')}<div class="bt"><button class="btn m1" data-tar="meu">\${x.meu?'Devolver para a Jana':'Assumir'}</button>\${x.meu?'':\`<button class="btn m1" data-tar="off">\${x.off?'Retomar':'Parar'}</button>\`}<button class="btn q m1" data-tar="fim">Cancelar</button></div>\`];},
 dec(i){const d=DEC[i],[f,g,tl]=LIG[i],est={aberta:['w','Esperando você'],depois:['dim',d.dp||''],sim:['f','Aprovada'],nao:['dim','Não vou fazer']}[d.s];
  return [d.t,\`<div><p>\${d.w}</p><p><b class="\${est[0]}">\${est[1]}</b><span class="dim"> · \${d.q}\${d.v?' · '+d.v:''}</span></p></div>
  <div><p class="gp">Telas ligadas</p><div class="telas">\${tl.map((x,j)=>\`<button class="arq" data-sub="tela|\${i}|\${j}">\${miniTela}<span><strong>\${x[1]}</strong><small>\${x[0]}</small></span></button>\`).join('')}</div></div>
  <div><p class="gp">Etapas</p>\${passos([...f.map(t=>[1,t]),...d.n.map(t=>[1,'Você disse: '+t]),[d.s==='aberta'?2:d.s==='sim'?1:0,'Você decidir'],...g.map(t=>[0,t])])}</div>
  <div class="pq"><dl class="fatos">\${d.f.map(([a,b])=>\`<div><dt>\${a}</dt><dd>\${b}</dd></div>\`).join('')}</dl>\${d.s==='aberta'?\`<p><b>Se você esperar:</b> \${d.e}</p>\`:''}<p class="dim">Vi em \${d.src}.\${d.s0?' '+d.s0:d.r?' Se quiser, posso fazer sozinha: '+min(d.r)+'.':''}</p></div>\${manda('fr','Responder à tarefa','Responder à tarefa')}\`];},
 tela(i,j){const [c,t,l,h,rz]=LIG[i][2][j],r=window.__go&&ROTA[c];const vt=r?\`<div class="seg-vt" role="group" aria-label="Como mostrar">\${['resumo','tela'].map(v=>\`<button data-vt="\${v}" aria-pressed="\${vtela===v}">\${v==='resumo'?'Resumo':'Tela'}</button>\`).join('')}</div>\`:'';if(r&&vtela==='tela')return [t,\`<div class="vt-barra">\${vt}<button class="btn amplia" data-amplia aria-pressed="\${cheia}">\${cheia?'Voltar para o lado':'Ampliar'}</button></div><div class="tlw"><iframe class="tl" data-r="\${r}" src="\${ladoUrl(r)}" title="\${c}"></iframe></div>\`];return [t,\`\${vt}<p class="dim">\${c}</p><dl class="ficha">\${l.map(([a,b],k)=>\`<div class="\${k===h?'vivo':''}"><dt>\${a}</dt><dd>\${b}</dd></div>\`).join('')}</dl>\${rz?'':'<p class="dim">O destaque é o dado que a Jana usou nesta decisão.</p>'}\${rz?\`<div><p class="gp">Rascunho da Jana</p><dl class="ficha">\${rz.map(([a,b,d])=>\`<div class="vivo"><dt>\${a}</dt><dd><span class="dim">\${b}</span> → \${d}</dd></div>\`).join('')}</dl><p class="dim">Nada foi gravado. O valor quem calcula é a tela de Compras; confira e toque em Salvar.</p>\${r?'<button class="btn p" data-vt="tela">Abrir a tela para salvar</button>':''}</div>\`:''}\${window.__go&&ROTA[c]?\`<button class="btn" data-rota="\${ROTA[c]}">Abrir em \${c.split(' › ')[1]}</button>\`:''}\`];},
 conferir(){return ['Conferir cobranças',\`<p class="dim">As cobranças paradas ficam num lugar só: Financeiro › A conferir. Lá dá para cobrar, quitar, dar baixa como perda ou arrumar o título.</p>\`];},
 lote(){const l=abertas().filter(d=>d.k==='msg'),o=abertas().length-l.length;return ['Aprovar várias',\`<div>\${l.map(d=>\`<label class="row"><span><strong>\${d.t}</strong><small>\${esc(d.m)}</small></span><input class="ck" type="checkbox" data-lt="\${d.id}" checked></label>\`).join('')}</div>\${o?\`<p class="dim">\${pl(o,'decisão fica de fora: envolve','decisões ficam de fora: envolvem')} dinheiro, nota ou preço.</p>\`:''}<button class="btn p" data-a="lotesim">Aprovar \${pl(l.length,'mensagem','mensagens')}</button>\`];},
 prontos(){return ['Artefatos',\`<p class="dim">Tudo que a Jana terminou. Abra, corrija ou peça uma mudança.</p><div class="arqs">\${[...DOCS.keys()].sort((a,b)=>(b>2?b:-b)-(a>2?a:-a)).map(i=>arq(i)).join('')}</div><div class="bt"><button class="btn m1" data-faz="q:Faça um orçamento de banner 3 x 1 m">Fazer orçamento</button><button class="btn m1" data-faz="q:Faça um relatório das vendas do mês">Fazer relatório</button></div>\`];},
 doc(i){/* Versões (UC-JUNICA-60, produção #12635): a 1 é a que a Jana entregou e nunca muda; cada Salvar do Corrigir guarda uma nova; Ver abre uma antiga só para leitura */const D=DOCS[i],vel=verDoc>=0&&D.vs?D.vs[verDoc]:null,d=vel?{...D,l:vel.l,p:vel.p,q:vel.q}:D,vs=D.vs||[],nv=vs.length,lv=nv>1?\`<details class="vers"><summary>Versões (\${nv})</summary>\${vs.map((v,k)=>[v,k]).reverse().map(([v,k])=>\`<div class="row"><span>Versão \${k+1} · \${esc(v.q)}</span>\${k===nv-1?'<span class="dim">Atual</span>':\`<button class="lk" data-a="verv" data-v="\${k}">Ver</button>\`}</div>\`).join('')}</details>\`:'',e=n=>docEd&&!vel?\` contenteditable="true" role="textbox" aria-label="\${esc(n)}"\`:'';return [esc(d.t),\`\${vel?\`<p class="aviso-v"><b>Versão \${verDoc+1}</b>, só para leitura. <button class="lk" data-a="veratual">Voltar à atual</button></p>\`:''}<p class="dim">\${d.q}</p>\${d.l?\`<div class="rola"><table><thead><tr>\${d.l[0].map(c=>\`<th scope="col">\${esc(c)}</th>\`).join('')}</tr></thead><tbody>\${d.l.slice(1).map((l,y)=>\`<tr>\${l.map((v,x)=>\`<td><div data-c="\${y+1}|\${x}"\${e(d.l[0][x]+' '+(y+1))}>\${esc(v)}</div></td>\`).join('')}</tr>\`).join('')}</tbody></table></div>\`:d.p.map((t,j)=>\`<p data-c="\${j}"\${e('Parágrafo '+(j+1))}>\${esc(t)}</p>\`).join('')}\${vel?'':\`<div class="bt"><button class="btn m1" data-a="doced">\${docEd?'Salvar':'Corrigir'}</button></div>\`}\${lv}\${vel?'':manda('fd','Peça uma mudança neste arquivo','Pedir uma mudança')}\`];},
 metas(){const form=(m,i)=>\`<form class="row cl fm" data-fm="\${i}"><input class="cp" name="n" required aria-label="Nome da meta" placeholder="Ex.: Pedidos novos" value="\${m?esc(m.n):''}"><span class="gx"><select name="u" aria-label="Medida">\${['R$','%'].map(u=>\`<option\${m?.u===u?' selected':''}>\${u}</option>\`).join('')}</select><input class="cp c2" name="al" required inputmode="numeric" aria-label="Valor da meta" placeholder="Meta" value="\${m?m.al.toLocaleString('pt-BR'):''}"></span><span class="bt"><button class="btn p m1">Salvar</button>\${m?\`<button type="button" class="btn q m1" data-mdel="\${i}">Apagar</button>\`:''}<button type="button" class="btn q m1" data-med="-1">Cancelar</button></span></form>\`;
  return ['Metas',\`<div class="num3"><span><small>No caixa hoje</small><b>R$ 18.420</b></span><span><small>Entra até domingo</small><b>R$ 31.250</b></span><span><small>Sai até domingo</small><b>R$ 24.900</b></span></div>\${grafico()}<p>Quinta é o dia mais apertado, mas o caixa não fica negativo.</p><div><p class="gp">Metas de dezembro<button class="lk" data-med="99">Nova meta</button></p>\${M.map((m,i)=>mEd===i?form(m,i):\`<div class="row cl"><span><strong>\${esc(m.n)}</strong><small>\${obs(m)}</small></span><div class="bar"><i style="width:\${Math.min(100,m.at/m.al*100)}%"></i></div><span class="gp"><span>\${val(m.at,m.u)} de \${val(m.al,m.u)}</span><button class="lk" data-med="\${i}" aria-label="Editar \${esc(m.n)}">Editar</button></span></div>\`).join('')}\${mEd===99?form(null,99):''}</div>\`];},
 ajustes(){const n=PV.filter(Boolean).length,s=(k,t,r,c)=>\`<details data-aj="\${k}"\${ABER.has(k)?' open':''}><summary><span><strong>\${t}</strong><small>\${r}</small></span>\${SETA}</summary><div class="dentro">\${c}</div></details>\`;
  if(souEq())return ['Ajustes',\`\${comoVe()}<div>\${s('avr','Avisos','O que chega no seu celular',[['Quando entrar um trabalho para você',true],['Quando o que você espera ficar pronto',true],['Resumo do seu dia às 7h',false]].map(a=>\`<label class="row"><span>\${a[0]}</span><input class="sw" type="checkbox"\${a[1]?' checked':''}></label>\`).join(''))}</div>\`];
  if(VIS)return ['Ajustes',\`\${comoVe()}<div>\${s('min','Suas áreas',juntar(areasDe(VIS)),\`<p class="dim">O dono da empresa passou estas áreas para você. Você vê e decide as tarefas delas. Pagamentos, preços, margem e metas ficam com ele.</p>\${AREA.map((a,i)=>QR[i]===VIS?\`<div class="row cl"><span><strong>\${a[0]}</strong><small>\${a[1]}</small></span></div>\`:'').join('')}\`)}
  \${s('avr','Avisos',pl(AVR.filter(a=>a[1]).length,'aviso ligado','avisos ligados'),AVR.map((a,i)=>\`<label class="row"><span>\${a[0]}</span><input class="sw" type="checkbox" data-avr="\${i}"\${a[1]?' checked':''}></label>\`).join(''))}</div>\`];
  return ['Ajustes',\`<label class="row" style="border:0"><span><strong>Jana \${pausa?'em pausa':'trabalhando'}</strong><small>\${pausa?'Ela responde, mas não faz nada sozinha.':'Desligue para ela parar de agir na hora.'}</small></span><input class="sw" type="checkbox" data-pausa\${pausa?'':' checked'} aria-label="Jana trabalhando"></label><p class="dim">Você também pode mudar tudo isto falando com ela.</p><div><button class="t" data-sub="metas">\${ic(IM,'an a')}<strong>Metas</strong><span></span><small>\${pl(M.length,'meta','metas')} de dezembro</small></button>
  \${s('pla','Plano',PLANO==='pro'?'Jana Pro · 63 de 100 trabalhos usados':'Jana no seu plano',PLANO==='pro'
   ?\`<div class="row cl"><span><strong>Jana Pro</strong><small>Por mês, para a empresa toda.</small></span></div>
     <div class="row cl"><span><strong>Respostas da IA</strong><small>Na conversa com a Jana</small></span><div class="bar"><i style="width:41%"></i></div><span class="gp">412 de 1.000</span></div>
     <div class="row cl"><span><strong>Trabalhos longos</strong><small>Levantamentos, relatórios e listas</small></span><div class="bar"><i style="width:63%"></i></div><span class="gp">63 de 100</span></div>
     <div class="bt"><button class="lk" data-plano="basica">Ver como fica sem o Pro</button></div>\`
   :PROCMP?cmp():\`<div class="row"><span>Respostas da IA neste mês<small>Na conversa com a Jana, para a empresa toda</small></span><span class="gp">412</span></div>
     <div class="row"><span>Conversa, resumo da manhã, decisões e metas<small>Incluídos no seu plano do oimpresso</small></span><span class="dim">Incluído</span></div>
     <div class="row"><span>Escrever e mandar as mensagens por você<small>Cobrança, lembrete e recado, depois do seu sim</small></span><span class="dim">Jana Pro</span></div>
     <div class="row"><span>Trabalhos longos<small>Levantamentos, relatórios e listas prontas</small></span><span class="dim">Jana Pro</span></div>
     <div class="row"><span>A equipe usar a Jana<small>Cada pessoa vê só o que pode</small></span><span class="dim">Jana Pro</span></div>
     <div class="bt"><button class="btn p m1" data-a="procmp">Conhecer o Jana Pro</button><button class="lk" data-plano="pro">Ver como fica no Pro</button></div>\`)}
  \${s('reg','Registro',pl(REG.length,'aprovação nos últimos 30 dias','aprovações nos últimos 30 dias'),'<p class="dim">Cada sim fica guardado aqui, com quem deu e por onde. Nada se apaga.</p>'+REG.map(r=>\`<div class="row cl"><span><strong>\${r[0]}</strong><small>\${esc(r[1])}</small><small>\${r[2]} aprovou \${r[3]} · \${r[4]}\${r[5]?' · Desfeita':''}</small></span></div>\`).join(''))}
  \${s('faz','O que ela faz sozinha',n?\`\${pl(n,'tipo de trabalho','tipos de trabalho')} sem perguntar\`:'Hoje ela sempre pergunta antes',PODE.map((p,i)=>\`<div class="row"><span>\${p[0]}</span><select aria-label="\${p[0]}" data-pode="\${i}">\${p[1].map((o,j)=>\`<option value="\${j}"\${PV[i]===j?' selected':''}>\${o}</option>\`).join('')}</select></div>\`).join('')+'<div class="row"><span>Pagamentos, preços e notas</span><span class="dim">Sempre pergunta</span></div>')}
  \${s('qrs','Quem responde',PLANO!=='pro'?'Tudo vem para você':QR.some(Boolean)?\`\${pl(QR.filter(Boolean).length,'área com alguém da equipe','áreas com alguém da equipe')}\`:'Tudo vem para você',\`<p class="dim">A pessoa escolhida recebe as tarefas da área na Jana dela, com aviso no WhatsApp, e decide. Elas saem da sua fila e voltam para você se ficarem sem resposta até o dia seguinte. Em Tarefas › Com a equipe você vê e pode decidir qualquer uma.</p>\${AREA.map((a,i)=>\`<div class="row"><span>\${a[0]}<small>\${a[1]}</small></span><select aria-label="Quem responde por \${a[0]}" data-qr="\${i}"\${PLANO!=='pro'?' disabled':''}>\${EQ.map((q,j)=>\`<option value="\${j}"\${(PLANO==='pro'?QR[i]:0)===j?' selected':''}>\${q}</option>\`).join('')}</select></div>\`).join('')}<div class="row"><span>Pagamentos, preços, margem e metas<small>E o que você mesmo pediu na conversa</small></span><span class="dim">Sempre com você</span></div>\${PLANO==='pro'&&QR.some(Boolean)?\`<div class="bt">\${[...new Set(QR.filter(Boolean))].map(q=>\`<button class="lk" data-vis="\${q}">Ver como \${EQ[q]} vê</button>\`).join('')}</div>\`:''}\${PLANO!=='pro'?'<div class="row cl"><span><strong>A equipe usar a Jana faz parte do Jana Pro</strong><small>No seu plano, as tarefas de todas as áreas vêm para você.</small></span><span class="bt"><button class="lk" data-plano="pro">Ver como fica no Pro</button></span></div>':''}\`)}
  \${s('avi','Avisos',pl(AV.filter(a=>a[1]).length,'aviso ligado','avisos ligados'),AV.map((a,i)=>\`<label class="row"><span>\${a[0]}</span><input class="sw" type="checkbox" data-av="\${i}"\${a[1]?' checked':''}></label>\`).join(''))}
  \${s('cli','Regras por cliente',pl(CLI.length,'cliente com cuidado especial','clientes com cuidado especial'),CLI.map((c,i)=>\`<div class="row"><span>\${esc(c[0])}<small>\${esc(c[1])}</small></span><button class="lk" data-cdel="\${i}" aria-label="Apagar regra de \${esc(c[0])}">Apagar</button></div>\`).join('')+'<form class="row cl" id="fc"><input class="cp" name="c" required aria-label="Cliente" placeholder="Cliente"><span class="gx"><input class="cp" name="r" required aria-label="Cuidado" placeholder="O que ela deve respeitar"><button class="btn m1">Adicionar</button></span></form>')}
  \${s('jei','Jeito de escrever',JEITO.length?'Aprendido com as suas correções':'Começando do zero',\`<div class="tags">\${JEITO.map((j,i)=>\`<button data-jei="\${i}" aria-label="Esquecer: \${esc(j)}">\${esc(j)}\${ic(X)}</button>\`).join('')||'<span class="dim">Vou aprender conforme você editar as mensagens.</span>'}</div>\${JEITO.length?'<button class="lk" data-a="zerar">Recomeçar do zero</button>':''}\`)}
  \${s('mem','O que ela sabe do negócio',pl(MEM.length,'anotação','anotações'),MEM.map((m,i)=>memEd===i?\`<form class="row" data-fmem="\${i}"><input class="cp" name="m" required aria-label="Anotação" value="\${esc(m)}"><button class="btn p m1">Salvar</button></form>\`:\`<div class="row"><span>\${esc(m)}</span><button class="lk" data-memed="\${i}" aria-label="Corrigir: \${esc(m)}">Corrigir</button><button class="lk" data-mem="\${i}" aria-label="Esquecer: \${esc(m)}">Esquecer</button></div>\`).join('')||'<p class="dim">Conte algo na conversa e ela lembra.</p>')}
  \${s('con','Conexões','WhatsApp conectado','<div class="row"><span>WhatsApp da empresa<small>Conectado</small></span></div><div class="row"><span>E-mail e agenda<small>Ela só lê. Nunca envia nem marca nada.</small></span><button class="btn m1">Conectar</button></div>')}
  \${s('mods','Módulos','Só o que você pode configurar nesta empresa',MODS.map((x,k)=>\`<div class="row cl"><span><strong>\${x.m}</strong><small>\${x.r}</small></span><span class="bt"><button class="btn m1" data-mod="\${k}" aria-pressed="\${!!x.v}">\${x.v?'Ligado':'Desligado'}</button><button class="lk">Abrir a tela completa</button></span>\${MCONF===k?\`<div class="bt" role="group" aria-label="Confirmar \${x.r}"><span class="dim">\${x.risco} Confirma a mudança?</span><button class="btn p m1" data-modsim="\${k}">Sim, mudar</button><button class="btn q m1" data-modnao="\${k}">Cancelar</button></div>\`:''}</div>\`).join(''))}
  </div>\`];}};
/* ---- trabalho da equipe ([W] 2026-12-31): o que cada pessoa faz hoje, lido da OS, da instalação e da tarefa avulsa.
   p = quem faz (índice em EQ; 0 = sem ninguém) · k = imp (pede os m² ao terminar) · inst (pede fotos e assinatura) · ac · av = avulsa
   e = fazer | fazendo | parado | feito · dp = só começa depois deste · dia 0 = hoje, 1 = depois, -1 = era ontem */
EQ.push('Diego','Lucas');
const FUN={2:'Produção',3:'Acabamento',4:'Impressão',5:'Instalação'};
const TR=[
 {p:4,k:'imp',os:1482,c:'Padaria Central',t:'Imprimir a lona da fachada',h:'8h',e:'feito',as:'9h35',m:'18',mt:'Lona 440 g',md:'6 x 3 m',l:'Impressora 1'},
 {p:4,k:'imp',os:1479,c:'Clínica Sorriso',t:'Imprimir o adesivo da vitrine',h:'9h30',e:'fazendo',ds:'9h42',pz:'Entrega hoje',m:'6',mt:'Vinil transparente',md:'4 x 1,5 m',l:'Impressora 1'},
 {p:4,k:'imp',os:1485,c:'Escola Aprender',t:'Imprimir o banner',h:'11h',e:'fazer',m:'3',mt:'Lona 440 g',md:'3 x 1 m',l:'Impressora 1'},
 {p:4,k:'imp',os:1480,c:'Mercado Central',t:'Imprimir a lona da promoção',h:'14h',e:'fazer',pz:'Entrega amanhã',m:'12',mt:'Lona 440 g',md:'6 x 2 m',l:'Impressora 1'},
 {p:4,k:'imp',os:1488,c:'Farmácia Vida',t:'Imprimir as placas',h:'Amanhã, 8h',e:'fazer',dia:1,m:'4',mt:'Vinil branco',md:'4 de 1 x 1 m',l:'Impressora 1'},
 {p:3,k:'ac',os:1482,c:'Padaria Central',t:'Colocar os ilhós na lona',h:'10h',e:'fazer',dp:0,mt:'24 ilhós',md:'6 x 3 m',l:'Bancada'},
 {p:3,k:'ac',os:1479,c:'Clínica Sorriso',t:'Laminar e recortar o adesivo',h:'11h',e:'fazer',dp:1,pz:'Entrega hoje',mt:'Laminação fosca',md:'4 x 1,5 m',l:'Bancada'},
 {p:3,k:'av',t:'Contar os ilhós que sobraram',h:'Até sexta',e:'fazer',dia:1,de:'Rafael pediu'},
 {p:5,k:'av',c:'Bar do Zé',t:'Medir a fachada',h:'Era ontem, 16h',e:'fazer',dia:-1,l:'Rua das Flores, 210',de:'Visita para orçamento'},
 {p:5,k:'inst',os:1471,c:'Prefeitura',t:'Instalar a placa da recepção',h:'14h',e:'fazer',l:'Praça Central, 50',eq:'Lucas e Rafael',vc:'Carro da empresa',md:'2 x 1 m',ck:[0,0,0]},
 {p:0,k:'ac',os:1486,c:'Studio Fit',t:'Refilar os cartões',h:'15h',e:'fazer',mt:'Couché 300 g',md:'1.000 cartões',l:'Guilhotina'},
 {p:0,k:'inst',os:1476,c:'Ótica Visão',t:'Instalar a letra caixa',h:'Amanhã, 9h',e:'fazer',dia:1,l:'Avenida Brasil, 1200',md:'3 x 0,6 m',ck:[0,0,0]}];
let TM={i:-1,m:'',v:''};
const PAROU=['Falta material','A arte está errada','A máquina parou','Vou fazer outra coisa'];
const prende=x=>x.dp!==undefined&&TR[x.dp].e!=='feito'?TR[x.dp]:null;
const meus=v=>TR.filter(x=>x.p===v),deHoje=x=>(x.dia||0)<=0;
const peso=x=>x.e==='fazendo'?0:x.e==='parado'?3:prende(x)?4:x.dia===-1?1:2;
const falta=v=>meus(v).filter(x=>x.e!=='feito'&&deHoje(x)).sort((a,b)=>peso(a)-peso(b)||TR.indexOf(a)-TR.indexOf(b));
/* o trabalho que a conversa mostra: parado vai para o fim, para a pessoa seguir com o próximo */
const daVez=v=>falta(v).find(x=>!prende(x));
/* só faz: tem trabalho e não responde por nenhuma área */
const souEq=()=>VIS>0&&!areasDe(VIS).length;
/* vê a equipe: o dono e quem responde pela Produção */
const veEq=()=>!VIS||QR[2]===VIS;
const estT=x=>x.e==='feito'?['f',100,'f','Pronto às '+x.as]:x.e==='fazendo'?['a',50,'a','Fazendo desde '+x.ds]:x.e==='parado'?['w',30,'ruim','Parado: '+min(x.mo)]:x.dia===-1?['w',10,'ruim','Atrasado']:prende(x)?['dim',5,'','Espera: '+min(prende(x).t)]:['w',10,x.pz?'w':'',x.pz||(x.dia===1?'Depois':'Para hoje')];
const linhaT=x=>{const [a,p,b,s]=estT(x);return \`<button class="t" data-sub="trab|\${TR.indexOf(x)}" aria-label="\${esc(x.t+(x.c?', '+x.c:'')+'. '+s)}">\${anel(a,p)}<strong>\${x.t}</strong><span class="dim">\${x.e==='feito'?'':x.h}</span><small><b class="\${b}">\${s}</b>\${x.c?' · '+x.c:''}</small></button>\`;};
const grupoT=(t,l,vazio)=>l.length||vazio?\`<div><p class="gp">\${t}\${l.length?\`<span>\${l.length}</span>\`:''}</p>\${l.map(linhaT).join('')||\`<p class="dim">\${vazio}</p>\`}</div>\`:'';
const maisT=(k,t,l)=>l.length?\`<details class="mais" data-aj="\${k}"\${ABER.has(k)?' open':''}><summary><span>\${t} (\${l.length})</span>\${SETA}</summary>\${l.map(linhaT).join('')}</details>\`:'';
const listaT=v=>{const l=falta(v);return grupoT('Agora',l.filter(x=>x.e==='fazendo'))+grupoT('Hoje',l.filter(x=>x.e!=='fazendo'),l.length?'':'Nada mais para hoje.')+\`<div>\${maisT('tdep','Próximos dias',meus(v).filter(x=>x.dia===1&&x.e!=='feito'))}\${maisT('tfei','Prontos hoje',meus(v).filter(x=>x.e==='feito'))}</div>\`;};
/* os botões de quem faz: os mesmos no cartão da conversa e na ficha ao lado */
const acoesT=x=>{const i=TR.indexOf(x),b=(k,r,c='')=>\`<button class="btn \${c}" data-tb="\${k}|\${i}">\${r}</button>\`,aq=TM.i===i?TM.m:'',o=prende(x);
 if(x.e==='feito')return \`<p class="f">Pronto às \${x.as}\${x.k==='imp'?\`, \${x.m} m² impressos\`:''}.</p>\`;
 if(aq==='parar')return \`<p class="dim">O que aconteceu? \${EQ[QR[2]]&&QR[2]?EQ[QR[2]]:'O dono da empresa'} fica sabendo na hora.</p><div class="bt">\${PAROU.map((m,j)=>\`<button class="btn" data-tb="motivo|\${i}|\${j}">\${m}</button>\`).join('')}\${b('volta','Voltar','q')}</div>\`;
 if(aq==='troca')return \`<p>Você ainda está fazendo outro: <b>\${min(TR[TM.o].t)}</b>. Paro esse e começo este?</p><div class="bt">\${b('trocasim','Parar e começar','p')}\${b('volta','Voltar','q')}</div>\`;
 if(aq==='m2')return \`<form data-tf="\${i}"><label class="row cl"><span>Quantos m² saíram da impressora?</span><input class="cp" name="m" inputmode="decimal" required pattern="[0-9]+([.,][0-9]+)?" title="Só o número, como 6 ou 6,5" value="\${esc(TM.v||x.m)}"></label><div class="bt"><button class="btn p">Terminei</button>\${b('volta','Voltar','q')}</div></form>\`;
 if(o)return \`<p class="dim">Começa quando \${EQ[o.p]} terminar: \${min(o.t)}. Eu aviso você.</p>\`;
 if(x.e==='fazendo'&&x.k==='inst'){const ok=x.ck.every(Boolean);return \`<div>\${['Foto de antes','Foto de depois','Assinatura do cliente'].map((r,j)=>\`<div class="row"><span>\${r}</span>\${x.ck[j]?'<span class="f">Feito</span>':\`<button class="btn m1" data-tb="ck|\${i}|\${j}">\${j===2?'Assinar':'Tirar foto'}</button>\`}</div>\`).join('')}</div>\${ok?'':'<p class="dim">Para terminar, faltam os itens acima.</p>'}<div class="bt"><button class="btn p" data-tb="fim|\${i}"\${ok?'':' disabled'}>Terminei</button>\${b('parar','Parar')}</div>\`;}
 if(x.e==='fazendo')return \`<div class="bt">\${b('fim','Terminei','p')}\${b('parar','Parar')}</div>\`;
 return \`<div class="bt">\${b('vai',x.e==='parado'?'Continuar':x.k==='inst'?'Cheguei no local':'Começar','p')}\${x.e==='parado'?'':b('parar','Não consigo fazer')}</div>\`;};
const fichaT=x=>\`<dl class="ficha">\${[['Cliente',x.c],['OS',x.os],['Medida',x.md],['Material',x.mt],[x.k==='inst'||x.k==='av'?'Endereço':'Onde',x.l],['Equipe',x.eq],['Carro',x.vc],['Origem',x.de],['Marcado para',x.h]].filter(f=>f[1]).map(([a,b])=>\`<div><dt>\${a}</dt><dd>\${b}</dd></div>\`).join('')}</dl>\`;
const etapasT=x=>x.os?\`<div><p class="gp">Etapas da OS \${x.os}</p>\${passos([[1,'Arte aprovada pelo cliente'],...TR.filter(y=>y.os===x.os).map(y=>[y.e==='feito'?1:y===x?2:0,y.t+(y.p?' · '+EQ[y.p]:' · sem ninguém')])])}</div>\`:'';
const quemT=x=>\`<label class="row"><span>Quem faz</span><select data-tq="\${TR.indexOf(x)}"><option value="0"\${x.p?'':' selected'}>Escolher</option>\${Object.keys(FUN).map(k=>\`<option value="\${k}"\${+k===x.p?' selected':''}>\${EQ[k]} · \${FUN[k]}</option>\`).join('')}</select></label>\`;
P.trab=i=>{const x=TR[i],meu=VIS&&x.p===VIS,[,,b,s]=estT(x);return [x.t,\`<p><b class="\${b}">\${s}</b></p>\${meu?(!cobre()&&souEq()&&x===daVez(VIS)?'':\`<div>\${acoesT(x)}</div>\`):x.e==='feito'?'':quemT(x)}\${fichaT(x)}\${etapasT(x)}\${x.os&&window.__go?'<button class="btn" data-rota="os">Abrir a OS</button>':''}\`];};
P.pes=i=>[EQ[i],\`<p class="dim">\${FUN[i]}</p>\${listaT(+i)}<div class="bt"><button class="btn m1" data-vis="\${i}">Ver a tela de \${EQ[i]}</button></div>\`];
P.semq=()=>{const l=TR.filter(x=>!x.p&&x.e!=='feito');return ['Sem ninguém',l.length?\`<p class="dim">Escolha quem faz. A pessoa é avisada na hora.</p>\${l.map(x=>\`<div>\${linhaT(x)}\${quemT(x)}</div>\`).join('')}\`:'<p class="dim">Todo trabalho tem alguém.</p>'];};
/* bloco da equipe em Tarefas: primeiro o que está travado, depois cada pessoa */
const pessoas=()=>Object.keys(FUN).map(Number).filter(v=>v!==VIS&&meus(v).length);
const blocoEq=(extra='')=>{const sn=TR.filter(x=>!x.p&&x.e!=='feito'),pr=TR.filter(x=>x.e==='parado'||x.dia===-1&&x.e==='fazer'),hj=TR.filter(x=>deHoje(x)),ft=hj.filter(x=>x.e==='feito').length;
 return \`<div><p class="gp">Com a equipe<span>\${ft} de \${hj.length} prontos hoje</span></p>
 \${sn.length?\`<button class="t" data-sub="semq">\${anel('w',75)}<strong>\${pl(sn.length,'trabalho sem ninguém','trabalhos sem ninguém')}</strong><span></span><small><b class="w">Escolha quem faz</b> · \${sn.map(x=>x.c).join(', ')}</small></button>\`:''}
 \${pr.map(x=>\`<button class="t" data-sub="trab|\${TR.indexOf(x)}">\${anel('w',30)}<strong>\${x.t}</strong><span></span><small><b class="ruim">\${estT(x)[3]}</b> · \${EQ[x.p]} · \${x.c||''}</small></button>\`).join('')}
 \${pessoas().map(v=>{const h=meus(v).filter(deHoje),f=h.filter(x=>x.e==='feito').length,g=h.find(x=>x.e==='fazendo'),n=falta(v).find(x=>!prende(x)&&x.e==='fazer');return \`<button class="t" data-sub="pes|\${v}">\${anel(g?'a':f===h.length?'f':'dim',h.length?Math.max(6,f/h.length*100):6)}<strong>\${EQ[v]}</strong><span class="dim">\${f} de \${h.length}</span><small>\${g?\`<b class="a">Agora</b> · \${g.t}\`:n?\`Ainda não começou · \${n.t}\`:h.length&&f===h.length?'<b class="f">Tudo pronto</b>':'Livre agora'}</small></button>\`;}).join('')}\${extra}</div>\`;};
/* a conversa de quem faz: um trabalho por vez, com os botões */
const cartaoT=()=>{const l=falta(VIS),x=daVez(VIS);if(!x)return \`<div class="feito">\${CHECK}<span>\${l.length?\`Agora é esperar: \${min(prende(l[0]).t)}. Eu aviso você.\`:'Tudo pronto por hoje. Bom trabalho!'}</span></div>\`;
 const o=l.filter(y=>y!==x)[0],[,,b,s]=estT(x);return \`<div class="m"><span class="av" aria-hidden="true">J</span><article class="card" aria-labelledby="ct"><div class="tit"><h2 id="ct" tabindex="-1">\${x.t}</h2><b>\${x.dia===-1?'':x.h}</b></div><p><b class="\${b}">\${s}.</b> \${[x.c,x.os&&'OS '+x.os,x.md,x.mt,x.l].filter(Boolean).join(' · ')} <button class="lk" data-sub="trab|\${TR.indexOf(x)}">Ver detalhes</button></p>\${acoesT(x)}\${o?\`<p class="dim"><small>Depois: \${min(o.t)}\${o.c?', '+o.c:''}.</small></p>\`:''}</article></div>\`;};
const relogio=()=>agora().replace(':','h');
const avisaDono=t=>CHAT.push({j:t,as:'prod',vis:0,ir:'tarefas',il:'Ver a equipe'});
const comeca=x=>{x.e='fazendo';x.ds=relogio();delete x.mo;diz('Começou: '+x.t);};
const termina1=x=>{x.e='feito';x.as=relogio();const s=TR.find(y=>y.dp===TR.indexOf(x)&&y.e!=='feito');TM={i:-1,m:'',v:''};fala({j:\`Pronto: \${min(x.t)}.\${s?\` Avisei \${EQ[s.p]}, que já pode \${min(s.t)}.\`:''}\`});};
document.addEventListener('click',e=>{const b=e.target.closest('[data-tb]');if(!b)return;e.stopPropagation();const [k,i,j]=b.dataset.tb.split('|'),x=TR[i];
 if(k==='vai'){const o=meus(x.p).find(y=>y.e==='fazendo');if(o){TM={i:+i,m:'troca',o:TR.indexOf(o),v:''};}else{TM={i:-1,m:'',v:''};comeca(x);}}
 else if(k==='trocasim'){const o=TR[TM.o];o.e='parado';o.mo=PAROU[3];TM={i:-1,m:'',v:''};comeca(x);}
 else if(k==='parar')TM={i:+i,m:'parar',v:''};
 else if(k==='volta')TM={i:-1,m:'',v:''};
 else if(k==='motivo'){x.e='parado';x.mo=PAROU[j];TM={i:-1,m:'',v:''};const g=+j<3;if(g)avisaDono(\`\${EQ[x.p]} parou um trabalho: <b>\${min(x.t)}</b>\${x.c?', '+x.c:''}. Motivo: \${min(x.mo)}.\`);fala({j:g?\`Anotei: \${min(x.mo)}. Já avisei quem cuida da produção. Quando resolver, toque em Continuar.\`:\`Parado: \${min(x.t)}. Fica na sua lista para depois.\`});}
 else if(k==='ck')x.ck[j]=1;
 else if(k==='fim'){if(x.k==='imp')TM={i:+i,m:'m2',v:''};else termina1(x);}
 tudo(true);if(k==='fim'&&TM.m==='m2')$('[data-tf] input')?.select();},true);
document.addEventListener('input',e=>{if(e.target.closest('[data-tf]'))TM.v=e.target.value;});
document.addEventListener('submit',e=>{const f=e.target.closest('[data-tf]');if(!f)return;e.preventDefault();e.stopPropagation();const x=TR[f.dataset.tf];x.m=f.elements.m.value.replace('.',',');termina1(x);tudo(true);},true);
document.addEventListener('change',e=>{const q=e.target.closest('[data-tq]');if(!q)return;const x=TR[q.dataset.tq],n=+q.value;if(x.e==='fazendo'&&n!==x.p){x.e='parado';x.mo='Mudou de pessoa';}x.p=n;if(n)diz(\`\${x.t}: com \${EQ[n]}. A pessoa foi avisada.\`);if(sub==='semq'&&!TR.some(y=>!y.p&&y.e!=='feito'))sub=null;topo();painel();});
/* o que quem faz pergunta ou avisa falando */
RESP.unshift(
 [{test:q=>souEq()&&/problema|falta|errad|quebr|n[ãa]o (consigo|d[áa])|parou/i.test(q)},()=>{const x=falta(VIS).find(y=>!prende(y));if(!x)return 'Você não tem trabalho aberto agora.';TM={i:TR.indexOf(x),m:'parar',v:''};return \`Entendi. Escolha abaixo o que aconteceu neste trabalho: \${min(x.t)}.\`;}],
 [{test:q=>souEq()&&/agora|pr[óo]xim|hoje|depois|fazer/i.test(q)},()=>{const l=falta(VIS);return l.length?\`Hoje faltam \${l.length}:<ul>\${l.map(x=>\`<li>\${x.dia===-1?'Atrasado':x.h}: \${min(x.t)}\${x.c?', '+x.c:''}</li>\`).join('')}</ul>\`:'Tudo pronto por hoje.';},'tarefas','Ver a lista'],
 [{test:q=>souEq()&&/meta|margem|pre[çc]o|caixa|dev|receb|venda/i.test(q)},'Isso fica com o dono da empresa. Eu ajudo com o seu trabalho de hoje.'],
 [{test:q=>veEq()&&/quem (est[áa]|t[áa]) (fazendo|livre)|fazendo o qu|como (est[áa]|t[áa]) a (equipe|produ)/i.test(q)},()=>\`Agora:<ul>\${pessoas().map(v=>{const g=meus(v).find(x=>x.e==='fazendo');return \`<li>\${EQ[v]}: \${g?min(g.t)+', desde '+g.ds:'livre'}</li>\`;}).join('')}</ul>\${TR.some(x=>!x.p&&x.e!=='feito')?\`\${pl(TR.filter(x=>!x.p&&x.e!=='feito').length,'trabalho está','trabalhos estão')} sem ninguém.\`:''}\`,'tarefas','Ver a equipe','prod']);
const FAZEQ=[['O que faço agora','A lista de hoje','M4 6h16M4 12h16M4 18h10','q:O que eu faço agora?'],['Avisar um problema','Material, arte ou máquina','M12 8v5M12 16.5v.1M21 12a9 9 0 1 1-18 0a9 9 0 0 1 18 0','q:Estou com um problema']];
const val=(v,u)=>u==='R$'?'R$ '+v.toLocaleString('pt-BR'):v+'%';
const obs=m=>m.at>=m.al?'Meta batida':m.u==='R$'?\`Faltam \${val(m.al-m.at,'R$')}. Dá \${val(Math.ceil((m.al-m.at)/17/10)*10,'R$')} por dia até o dia 31\`:m.o||'Começo a medir hoje';
const grafico=()=>{const W=350,H=132,x=i=>18+i*(W-36)/6,y=v=>H-20-v*3.9,p=CX.map(([,v],i)=>x(i).toFixed(1)+' '+y(v).toFixed(1));
 return \`<svg class="graf" viewBox="0 0 \${W} \${H}" role="img" aria-label="Saldo previsto do caixa: 18 mil hoje, 6 mil na quinta, 25 mil no domingo"><path d="M\${x(0)} \${H-20}L\${p.join('L')}L\${x(6)} \${H-20}Z" fill="var(--accent-soft)"/><path d="M\${p.join('L')}" fill="none" stroke="var(--accent)" stroke-width="2.5" stroke-linejoin="round"/><circle cx="\${x(3)}" cy="\${y(6.2)}" r="5" fill="var(--surface)" stroke="var(--accent)" stroke-width="2.5"/><text class="f1" x="\${x(3)}" y="\${y(6.2)-14}" text-anchor="middle">R$ 6.200</text>\${CX.map(([d],i)=>\`<text x="\${x(i)}" y="\${H-3}" text-anchor="middle"\${i===3?' class="f1"':''}>\${d}</text>\`).join('')}</svg>\`;};
const painel=foco=>{const e=$('#lado'),era=e.dataset.k,k=pn+(sub||'')+(/^tela/.test(sub||'')?'|'+vtela:''),y=e.querySelector('.lc')?.scrollTop||0;e.hidden=!pn;e.classList.toggle('novo',!!pn&&!era);e.dataset.k=pn?k:'';if(cheia&&!(pn&&/^tela/.test(sub||'')&&vtela==='tela'))amplia(false);if(!pn){e.innerHTML='';abasTopo();return;}
 if(era===k&&!foco&&e.querySelector('iframe.tl')){abasTopo();return;}
 const [v,i,j]=sub?sub.split('|'):[pn],[t,c]=P[v](i,j);e.classList.toggle('larga',/^(dec|tela|tarefa|doc)/.test(sub||''));e.setAttribute('aria-label',t.replace(/&#\\d+;/g,''));
 const reg=/^(tela|doc)/.test(sub||''),nome=t.replace(/&#\\d+;/g,'');if(reg){const n=AB().findIndex(x=>x.ch===nome);if(n<0){AB().push({ch:nome,pn,sub,t});if(AB().length>3)AB().shift();}else Object.assign(AB()[n],{pn,sub,t});ON_DE[as]=nome;}
 const ativa=reg?nome:'',abas=reg?\`<select class="cp abas-m" data-abasel aria-label="Abertos ao lado">\${AB().map((x,n)=>\`<option value="\${n}"\${x.ch===ativa?' selected':''}>\${x.t}</option>\`).join('')}</select>\`:'';
 e.innerHTML=\`\${reg?\`<h2 tabindex="-1" id="lh" class="so-leitor">\${t}</h2>\`:''}<div class="lt\${reg?' reg':''}">\${sub?\`<button data-a="sobe" aria-label="Voltar">\${ic('M15 6l-6 6 6 6')}</button>\`:''}\${reg?'':\`<h2 tabindex="-1" id="lh">\${t}</h2>\`}\${abas}\${cobre()?'<button data-a="fecha" class="btn q m1 volta-conv">Voltar à conversa</button>':\`<button data-a="fecha" aria-label="Fechar o painel">\${ic(X)}</button>\`}</div><div class="lc" tabindex="-1">\${c}</div>\`;
 abasTopo();const tw=e.querySelector('.tlw');if(tw)roTela.observe(tw);try{aplicaDiv()}catch{}if(era===k)e.querySelector('.lc').scrollTop=y;if(foco)(emReg()&&getComputedStyle($('#abt')).display!=='none'&&$('#abt [aria-current]')||$('#lh')).focus({preventScroll:true});};
/* as abas ficam na barra de cima; a ativa é o registro que o painel mostra agora */
const abasTopo=()=>{const e=$('#abt'),on=emReg()?ON_DE[as]:null;e.hidden=!AB().length;e.innerHTML=AB().map((x,n)=>\`<div class="aba\${x.ch===on?' on':''}"><button data-aba="\${n}" aria-controls="lado"\${x.ch===on?' aria-current="true"':''} title="\${esc(x.ch)}">\${x.t}</button><button data-abax="\${n}" aria-label="Fechar \${esc(x.ch)}" title="Fechar">\${ic(X)}</button></div>\`).join('')+(on?\`<button class="esconde" data-a="fecha" aria-label="Esconder o painel" title="Esconder o painel (Esc)">\${ic('M4 5h16v14H4zM15 5v14')}</button>\`:'');};
const abrir=(k,s=null)=>{if(cobre())hAb=false;pn=k;sub=s;docEd=false;verDoc=-1;mEd=memEd=-1;topo();painel(true);};
const tudo=(f,r)=>{topo();conversa(f,r);painel();};
/* no celular o painel cobre a conversa: voltar a ela fecha o painel */
/* ---- voz: a pessoa fala, a pausa envia, a Jana responde falando. O texto fica sempre na tela.
   DIT e TTS só existem no Artefato publicado; sem eles o microfone some e tudo segue por escrito. */
let DIT=null,TTS=null,ouv='idle',falando=false,enviarVoz=false,pausaVoz=0,idioma='pt-BR',avisoVoz='';
const ler=h=>{if(!TTS)return;const d=new DOMParser().parseFromString(h,'text/html').body.textContent;TTS.speak(d,{language:'pt-BR'}).catch(e=>{if(e?.code==='not_granted'){TTS=null;conversa();}});};
const campoVoz=t=>{rasc=t;const q=$('#q');if(q)q.value=t;};
const terminar=()=>{clearTimeout(pausaVoz);enviarVoz=true;DIT.stop().catch(()=>{});};
const ouvir=()=>{if(!DIT)return;if(ouv==='listening')return terminar();if(ouv!=='idle')return;avisoVoz='';enviarVoz=false;campoVoz('');if(falando)TTS.stop();
 DIT.start(idioma?{language:idioma}:undefined).catch(e=>{const c=e?.code;if(c==='stopped')return;if(c==='unavailable'&&idioma){idioma='';avisoVoz='Não consegui ouvir. Toque no microfone de novo.';}else if(c==='unavailable'||c==='not_granted'){DIT=null;avisoVoz='O microfone não está liberado aqui. Dá para continuar escrevendo.';}else if(c!=='dismissed')avisoVoz='Não consegui ouvir. Tente de novo ou escreva.';conversa();});};
const ligarVoz=async()=>{const usa=window.claude?.use;if(!usa)return;
 Promise.resolve(usa('tts')).then(t=>{if(!t)return;TTS=t;t.onState(({state})=>{const f=state==='speaking';if(f!==falando){falando=f;const b=$('[data-a=ler]');if(b)b.textContent=f?'Parar':'Ouvir';}});conversa();}).catch(()=>{});
 const d=await usa('dictation');if(!d)return;DIT=d;let base='';
 d.onPartial(({text})=>{if(text){clearTimeout(pausaVoz);campoVoz((base+text).trimStart());}});
 d.onFinal(({text})=>{base=(base+text).trimStart();campoVoz(base);clearTimeout(pausaVoz);if(ouv==='listening')pausaVoz=setTimeout(terminar,1600);});
 d.onState(({state})=>{ouv=state;if(state==='idle'){clearTimeout(pausaVoz);const q=base.trim();base='';if(enviarVoz&&q){enviarVoz=false;perguntar(q,true);return;}enviarVoz=false;}conversa();});
 conversa();};
const larg=()=>$('.main').clientWidth||innerWidth,cobre=()=>larg()<680;
const praConversa=()=>{if(!cobre())return;hAb=false;if(pn){pn='';sub=null;}};

/* ---- ações ---- */
const enviar=c=>{c.s='indo';c.tm=setTimeout(()=>{c.h=agora();c.s=c.ids.length===1&&c.ids[0]===7&&!DEC[7].dx?'erro':'ok';const e=$(\`[data-log="\${c.n}"]\`);if(e)e.outerHTML=registro(c);diz(c.s==='erro'?'Não consegui enviar. Escolha outro contato.':'Feito.');},7000);};
const decidida=msg=>{modo='';praConversa();const l=fila();if(l.length)atual=l[0].id;if(/^(dec|tela)/.test(sub||''))sub=pn&&l.length?'dec|'+atual:null;tudo(true);diz(msg+(!l.length?' Tudo decidido.':$('#ct')?' Próxima: '+DEC[atual].t:''));};
const guarda=d=>{const t=$('#txt').value.trim();if(t&&t!==d.m){d.m=t;d.ed=1;}};
/* a decisão volta para o chamado de mesmo número (window.CHAMADOS): aprovado conclui, ajuste volta ao Claude, passar vai para a equipe */
const noChamado=(d,como)=>{const C=window.CHAMADOS;if(d.k!=='cham'||!C)return;const id=+d.q.match(/\\d+/)[0],t={sim:d.eq?['Passou para a equipe',{quem:'Equipe',espera:false}]:['Aprovado na Jana e publicado',{status:'closed',fim:'Resolvido',resposta:d.m,espera:false}],ajuste:['Voltou para ajuste',{quem:'Claude',espera:false}],nao:['Recusado na Jana',{status:'closed',fim:'Não vamos fazer',resposta:'O pedido foi avaliado e não vai ser feito.',espera:false}]}[como];C.lista=C.lista.map(x=>{if(x.id!==id)return x;d.ant=x;return {...x,...t[1],hist:[{t:t[0],q:'Wagner',at:C.AGORA},...(x.hist||[])]};});};
const desfazChamado=d=>{const C=window.CHAMADOS;if(d.ant&&C){C.lista=C.lista.map(x=>x.id===d.ant.id?d.ant:x);d.ant=null;}};
const aprovar=()=>{const d=DEC[atual];if(d.s!=='aberta')return;if(modo==='editar')guarda(d);const k=REGRA[d.id];d.s='sim';noChamado(d,'sim');const c={ids:[d.id],n:++seq};fala(c);enviar(c);
 if(d.ed&&d.k==='msg')fala({j:'Você mudou o texto. Vou aprender com isso: quando as suas correções se repetirem, passo a escrever do seu jeito.',ap:d.id});
 else if(k&&!PV[k[0]]&&!perg.has(k[0])){perg.add(k[0]);fala({j:\`\${d.r}: posso fazer sozinha das próximas vezes?\`,ap:d.id,op:[['Pode','rg1|'+d.id],['Continue perguntando','rg0|'+d.id]]});}
 decidida('Aprovado.');};
const responde=o=>{const [k,i]=o.split('|'),c=CHAT.find(x=>x.op?.some(y=>y[1]===o));delete c.op;delete c.ap;
 if(k==='ap1'){JEITO.push('Segue o texto que você deu para '+DEC[i].dest[DEC[i].dx].split(',')[0]);c.j='Combinado, vou escrever assim. Dá para esquecer em Ajustes.';}
 else if(k==='rg1'){const g=REGRA[i];PV[g[0]]=g[1];DEC[i].reg=1;c.j=\`Combinado. \${PODE[g[0]][0]}: \${min(PODE[g[0]][1][g[1]])}.\`;c.ir='ajustes';c.il='Ver em Ajustes';}
 else if(k==='av1'){const x=AVS[i];x.rg=1;ROT.unshift({t:x.reg,p:'Regra criada por você agora'});c.j='Combinado: '+x.reg.toLowerCase()+'. A regra está em Tarefas, na agenda e rotinas, e dá para desfazer lá.';c.ir='ag';c.il='Ver rotinas';}
 else c.j={ap0:'Certo, valeu só para esta vez.',rg0:'Certo, continuo perguntando.',av0:'Certo, continuo avisando cada vez.',nf1:'Deixei a conta de R$ 980 em contas a pagar, com vencimento dia 28. Pagar continua passando por você.',nf0:'Certo, não lancei.'}[k];
 tudo();diz(c.j);};
/* dizer vale o mesmo que mexer no painel. Dinheiro, preço e nota nunca entram em regra */
const mandou=q=>{if(/^(pode (mandar|enviar|aprovar|pagar)|manda|mande|aprov[aeo]r?|confirmo)\\b.{0,25}$/i.test(q)&&!/sozinha|sem (me )?perguntar/i.test(q))return {j:'Para aprovar, toque em Sim na mensagem. Assim nada sai por engano.'};
 const lq=q.match(/^(?:lembre|guarde|anote)(?:-se)? (?:de )?que (.+)/i);if(lq){const t=lq[1][0].toUpperCase()+lq[1].slice(1).replace(/[.!]$/,''),A=assunto(as);(A.mem||MEM).push(t);return {j:A.mem?\`Guardei, e vale só em \${esc(A.n)}.\`:'Guardei. Vale para todos os assuntos.'};}
 if(/bar do zé/i.test(q))return {j:HIST[3][2]};
 if(/sozinha|sem (me )?perguntar/i.test(q)){if(/\\bpag(ar|ue|amento)|preço|\\bnota/i.test(q))return {j:'Pagamentos, preços e notas sempre passam por você. Isso não vira regra.'};
  const i=[/cobr/i,/avis|atras/i,/orçament/i,/material|compr|lona/i,/recompra|oferec/i].findIndex(x=>x.test(q));if(i<0)return {j:'Posso, mas me diga qual trabalho: cobrar, avisar atraso, retomar orçamento, pedir material ou oferecer recompra.'};
  const n=+(q.match(/\\d[\\d.]*/)?.[0]||'0').replace(/\\./g,''),o=PODE[i][1];let v=1;if(i===0&&n>=2000)v=2;if((i===0&&n&&n<500)||(i===3&&n&&n<1000))return {j:\`O menor limite que tenho para isso é \${o[1].replace('Sozinha ','')}. Quer usar esse?\`};PV[i]=v;
  return {j:\`Combinado. \${PODE[i][0]}: \${min(o[v])}.\`,ir:'ajustes',il:'Ver em Ajustes'};}
 if(/^(pare|para|pausa|pausar)( tudo)?[.!]?$/i.test(q)){pausa=true;return {j:'Parei. Respondo, mas não faço nada sozinha até você mandar voltar.'};}
 if(/^(pode )?(volte|voltar)( a trabalhar)?[.!]?$/i.test(q)){pausa=false;return {j:'Voltei a trabalhar.'};}
 const nv=/(fa[çz]|mont|prepar)\\S* .*orçamento/i.test(q)?'orc':/(fa[çz]|mont|prepar)\\S* .*relat/i.test(q)?'rel':'';
 if(nv){let i=DOCS.indexOf(NOVO[nv]);if(i<0)i=DOCS.push(NOVO[nv])-1;return {j:nv==='orc'?'Pronto, com os preços da sua tabela. Não mandei para ninguém.':'Pronto. A segunda semana vendeu menos que a primeira.',doc:i};}
 if(/^(me )?lembr|tod[oa]s? (as |os )?(dia|semana|mês|segunda|terça|quarta|quinta|sexta)/i.test(q)){ROT.unshift({t:esc(q[0].toUpperCase()+q.slice(1)),p:'Pedido por você agora'});return {j:'Anotado. Está em Tarefas, na agenda e rotinas.',ir:'ag',il:'Ver rotinas'};}};
const perguntar=(q,voz)=>{rasc='';menu=false;recolhe=fila().length>0;praConversa();const r=RESP.find(x=>x[0].test(q)),m=mandou(q),para=as==='tudo'&&!m&&r?.[4]||as;fala({eu:q,as:para});fala(m||(r?{j:r[1].call?r[1]():r[1],ir:r[2],il:r[3]}:{j:'Neste protótipo eu respondo sobre caixa, quem está devendo e atrasos, faço orçamento e relatório de exemplo e aceito regras e lembretes. Na tela de verdade, uso os dados da empresa.'}));CHAT[CHAT.length-1].as=para;tudo(true,true);if(voz)ler(CHAT[CHAT.length-1].j);};
const fazer=k=>{menu=false;praConversa();if(k==='foto'){fala({eu:'Nota da Lonas do Sul',foto:1},{j:'Li a nota: 2 rolos de lona, R$ 980, vence dia 28. Lanço em contas a pagar?',op:[['Lançar','nf1|0'],['Não lançar','nf0|0']]});tudo(true,true);}
 else if(k==='tarefa'){conversa();abrir('tarefas');$('#ft-t').focus();}
 else if(k[0]==='q')perguntar(k.slice(2));else{rasc=k.slice(2);tudo();const q=$('#q');q.focus();q.setSelectionRange(rasc.length,rasc.length);}};
const nova=(t,p,d)=>{const x={t:esc(t),p,d:d.map((x,i)=>[i?0:2,x]),fim:[\`Terminei: \${esc(t)}.\`,{t,p:['Neste protótipo o arquivo é de exemplo. Na tela de verdade, aqui vem o resultado feito com os dados da sua empresa.']}]};TAR.unshift(x);if(/^tarefa/.test(sub||''))sub='tarefa|'+(+sub.split('|')[1]+1);termina(x,15000);};
/* ela volta sozinha quando termina. A mensagem entra abaixo da decisão aberta, para o botão Sim não sair do lugar
   debaixo do dedo, e o que a pessoa está escrevendo não se perde. Parada, assumida ou em pausa: espera. */
const termina=(x,ms)=>setTimeout(()=>{const i=TAR.indexOf(x);if(i<0)return;if(pausa||x.off||x.meu)return termina(x,5000);
 TAR.splice(i,1);const n=DOCS.push({...x.fim[1],q:'Agora',nv:1})-1;if(/^tarefa/.test(sub||'')){const j=+sub.split('|')[1];sub=j===i?null:j>i?'tarefa|'+(j-1):sub;}
 if(AV[2][1])CHEGOU.push({j:x.fim[0],doc:n,fim:1,as:'tudo'});
 const a=document.activeElement,id=a?.id,p=a?.selectionStart,t=$('#txt')?.value;topo();conversa();{const th=$('#th'),u=th.querySelector('.in').lastElementChild;if(CHEGOU.length&&(as!=='tudo'||u.offsetTop+u.offsetHeight>th.scrollTop+th.clientHeight)){aviso=true;conversa();}}if(t!==undefined)$('#txt').value=t;if(pn&&!$$('#lado input:not([type=checkbox])').some(e=>e.value)&&!docEd)painel();
 if(id&&!a.isConnected){const e=$('#'+id);e?.focus({preventScroll:true});if(p!=null)e?.setSelectionRange?.(p,p);}diz(x.fim[0]);},ms);

document.addEventListener('click',e=>{const dt=e.target.closest('summary')?.parentNode;if(dt?.dataset.aj)ABER[dt.open?'delete':'add'](dt.dataset.aj);
 const b=e.target.closest('button');if(menu&&!e.target.closest('#faz')&&b?.dataset.a!=='mais'){menu=false;conversa();if(!b)return;}if(!b)return;const s=b.dataset,d=DEC[atual],a=s.a;
 if(s.rota)window.__go(s.rota);
 else if(s.vt){vtela=s.vt;if(vtela!=='tela')amplia(false);painel(true);}
 else if(s.amplia!==undefined)amplia(!cheia);
 else if(s.pn){if(s.pn==='ag'){ABER.add('ag');abrir('tarefas');$('[data-aj=ag]').scrollIntoView({block:'start'});}else if(s.pn==='qrs'){ABER.add('qrs');abrir('ajustes');$('[data-aj=qrs]').scrollIntoView({block:'start'});}else if(s.pn==='conferir')window.__selectRoute&&window.__selectRoute('fin-conferir');else if(pn===s.pn&&!sub&&!s.fica&&b.closest('#abre')){pn='';topo();painel();volteFoco(s.pn);}else abrir(s.pn);}
 else if(s.aba!==undefined){const x=AB()[+s.aba];if(emReg()&&x.ch===ON_DE[as])$('#lado .lc')?.focus?.();else abrir(x.pn,x.sub);}
 else if(s.abax!==undefined){const n=+s.abax,era=emReg()&&AB()[n].ch===ON_DE[as];AB().splice(n,1);if(era){const x=AB()[Math.min(n,AB().length-1)];x?abrir(x.pn,x.sub):abrir(pn);}else painel();$('[data-aba]')?.focus();}
 else if(s.sub==='conferir'){window.__selectRoute&&window.__selectRoute('fin-conferir');}
 else if(s.sub){if(s.sub.startsWith('tela'))volta=sub;abrir(pn||'tarefas',s.sub);}
 else if(s.doc!==undefined){DOCS[s.doc].nv=0;abrir(pn==='tarefas'?'tarefas':'prontos','doc|'+s.doc);conversa();}
 else if(a==='fecha'){amplia(false);const k=pn;pn='';sub=null;ON_DE[as]=null;topo();painel();volteFoco(k);}
 else if(s.mod!==undefined){const k=+s.mod;if(MODS[k].risco){MCONF=k;painel();}else{MODS[k].v=!MODS[k].v;painel();diz('Salvo.');}}
 else if(s.modsim!==undefined){const k=+s.modsim;MODS[k].v=!MODS[k].v;MCONF=-1;painel();diz('Salvo.');}
 else if(s.modnao!==undefined){MCONF=-1;painel();}
 else if(a==='tela'){const x=AB().find(y=>y.ch===ON_DE[as])||AB()[AB().length-1];if(x)abrir(x.pn,x.sub);}
 else if(a==='voltadec'){recolhe=false;conversa(true);}
 else if(a==='procmp'){PROCMP=!PROCMP;painel();}
 else if(a==='sobe'){abrir(pn,sub?.startsWith('tela')?volta:null);conversa();}
 else if(s.ir!==undefined){atual=+s.ir;segue=true;if(!aqui(atual))as='tudo';modo='';if(cobre())praConversa();else if(pn){pn='tarefas';sub='dec|'+atual;}tudo(true);}
 else if(s.det!==undefined){const k='dec|'+s.det;if(pn==='tarefas'&&sub===k){sub=null;painel();}else abrir('tarefas',k);conversa();}
 else if(a==='limpa'){FIL=FES='';FAB=false;lista();$('[data-a=filab]')?.focus();}
 else if(a==='filab'){FAB=FAB==='f'?false:'f';lista();$(FAB?'.fp button':'[data-a=filab]')?.focus();}
 else if(a==='novo'){FAB=FAB==='n'?false:'n';lista();$(FAB?'.fp button':'[data-a=novo]')?.focus();}
 else if(a==='fil'){FIL=FIL===s.k?'':s.k;FAB=false;lista();$('[data-a=filab]')?.focus();}
 else if(a==='ramo'){RAMO[RAMO.has(s.k)?'delete':'add'](s.k);lista();$('[data-a=ramo][data-k="'+s.k+'"]')?.focus();}
 else if(s.ped!==undefined){const x=PED[+s.ped];if(x.es==='trab'){diz('A Jana ainda está pesquisando.');return;}x.es='conc';rasc='';menu=false;praConversa();if(!x.dito){x.dito=1;fala({eu:x.t,as:'tudo'},{j:x.res,as:'tudo'});}as='tudo';tudo(true,true);}
 else if(a==='fes'){FES=FES===s.k?'':s.k;FAB=false;lista();$('[data-a=filab]')?.focus();}
 else if(s.tr){const [k,i]=s.tr.split('|');DEC[+i].novo=0;atual=+i;segue=true;recolhe=false;if(as!==k)trocar(k);else{modo='';praConversa();tudo(true);}lista();}
 else if(s.q){if(s.avl!==undefined)AVS[+s.avl].l=1;perguntar(s.q);}
 else if(a==='avregra'){const i=AVS.findIndex(x=>x.reg&&!x.rg);fala({j:AVS[i].rq,as:'avi',op:[['Sim, só quando der erro','av1|'+i],['Deixar como está','av0|'+i]]});tudo(true,true);}
 else if(s.faz)fazer(s.faz);
 else if(s.op?.startsWith('rel|'))window.dispatchEvent(new CustomEvent('oi:relatar',{detail:'meus'}));
 else if(s.op)responde(s.op);
 else if(s.nao){d.s='nao';noChamado(d,'nao');fala({ids:[d.id],x:1,n:++seq});decidida('Não vou fazer.');}
 else if(s.dp){d.s='depois';d.dp=s.dp;fala({ids:[d.id],dp:s.dp,n:++seq});decidida('Trago de volta: '+s.dp.toLowerCase()+'.');}
 else if(s.volta!==undefined){atual=+s.volta;segue=true;if(!aqui(atual))as='tudo';DEC[atual].s='aberta';CHAT.splice(CHAT.findIndex(c=>c.dp&&c.ids[0]===atual),1);modo='';praConversa();tudo(true);}
 else if(s.desfaz||s.outro){const k=CHAT.findIndex(c=>c.n===+(s.desfaz||s.outro)),c=CHAT[k];clearTimeout(c.tm);CHAT.splice(k,1);c.ids.forEach(i=>{DEC[i].s='aberta';desfazChamado(DEC[i]);if(DEC[i].reg){PV[REGRA[i][0]]=0;DEC[i].reg=0;}if(s.outro)DEC[i].dx=1;for(let j=CHAT.length;j--;)if(CHAT[j].ap===i)CHAT.splice(j,1);});atual=c.ids[0];segue=true;if(!aqui(atual))as='tudo';modo='';tudo(true);diz('Voltou para a sua fila.');}
 else if(s.ag){AG[s.ag]=['16h',AG[s.ag][1],'Mudada por você agora',0];fala({j:'Mudei a entrega do Studio Fit para 16h. O carro fica livre para a instalação das 14h.'});tudo(true);diz('Entrega mudada para 16h.');}
 else if(s.sug){const [i,v]=s.sug.split('|'),x=SUG.splice(i,1)[0];if(v==='1'){nova(x.t,'Comecei agora',[...x.d,'Trazer para você aprovar']);}topo();painel(true);}
 else if(s.rot){ROT[s.rot].off=!ROT[s.rot].off;painel();$(\`[data-rot="\${s.rot}"]\`).focus();}
 else if(s.tar){const i=+sub.split('|')[1],x=TAR[i];if(s.tar==='fim'){TAR.splice(i,1);sub=null;}else if(s.tar==='meu')x.meu=x.off=x.meu?0:1;else x.off=x.off?0:1;topo();painel(true);}
 else if(s.cf){const [i,r]=s.cf.split('|');CONF[i].r=r;painel(true);}
 else if(s.med!==undefined){mEd=+s.med;painel();$('.fm .cp')?.focus();}
 else if(s.mdel){M.splice(+s.mdel,1);mEd=-1;painel(true);}
 else if(s.cdel){CLI.splice(+s.cdel,1);painel(true);}
 else if(s.jei){JEITO.splice(+s.jei,1);painel(true);}
 else if(s.memed){memEd=+s.memed;painel();$('[data-fmem] .cp').focus();}
 else if(s.mem){MEM.splice(+s.mem,1);painel(true);}
 else if(a==='zerar'){JEITO.length=0;painel(true);}
 else if(a==='verv'){verDoc=+s.v;docEd=false;painel();$('[data-a=veratual]')?.focus();}
 else if(a==='veratual'){verDoc=-1;painel();$('[data-a=doced]')?.focus();}
 else if(a==='doced'){const D=DOCS[sub.split('|')[1]],cp=x=>x&&JSON.parse(JSON.stringify(x));if(docEd&&!D.vs)D.vs=[{q:'Feita pela Jana',l:cp(D.l),p:cp(D.p)}];if(docEd){$$('[data-c]').forEach(c=>{const [y,x]=c.dataset.c.split('|'),v=c.innerText.trim();if(D.l)D.l[y][x]=v;else D.p[y]=v;});D.q='Corrigido por você agora';D.vs.push({q:'Corrigida por você agora',l:cp(D.l),p:cp(D.p)});}docEd=!docEd;painel();$(docEd?'[data-c]':'[data-a=doced]').focus();}
 else if(a==='lotesim'){const ids=$$('[data-lt]:checked').map(x=>+x.dataset.lt);if(!ids.length)return;ids.forEach(i=>DEC[i].s='sim');const c={ids,n:++seq};fala(c);enviar(c);sub=null;decidida('Aprovadas.');}
 else if(a==='mais'){menu=!menu;conversa();(menu?$('#faz button'):$('[data-a=mais]')).focus();}
 else if(a==='chegou'){aviso=false;if(as!=='tudo')trocar('tudo');else conversa();const th=$('#th');th.scrollTop=th.scrollHeight;th.querySelector('.in').lastElementChild.querySelector('button')?.focus({preventScroll:true});}
 else if(a==='segue'){segue=true;conversa(true);}
 else if(a==='editar'){if(modo==='editar'){guarda(d);modo='';}else modo='editar';conversa(true);$('#txt')?.focus();}
 else if(a==='nao'||a==='depois'){modo=a;conversa(true);$('.card .btn')?.focus({preventScroll:true});}
 else if(a==='ajuste'){modo=a;conversa(true);$('#aj')?.focus();}
 else if(a==='ajsim'){const t=$('#aj').value.trim();if(!t){$('#aj').focus();diz('Escreva o que falta ajustar.');return;}d.n.push(t);d.s='depois';d.dp='Em ajuste';noChamado(d,'ajuste');fala({eu:t},{ids:[d.id],aj:1,n:++seq});decidida('Ajuste pedido.');}
 else if(a==='voltar'){modo='';conversa(true);}
 else if(a==='sim')aprovar();
 else if(a==='acordar'){pausa=false;tudo();}
 else if(a==='ouvir')ouvir();
 else if(a==='ler'){if(falando)TTS.stop();else{const l=abertas().filter(d=>d.h);ler(\`\${l.length?\`\${l.length===1?'Uma coisa precisa':l.length+' coisas precisam'} de você hoje. \${l.map(d=>d.t+'. '+d.q+'.').join(' ')}\`:'O que era para hoje já está resolvido.'}\`);}}
 else if(s.as)trocar(s.as);
 else if(s.asm){assunto(as).mem.splice(+s.asm,1);conversa();$('#q').focus({preventScroll:true});}
 else if(a==='novoas'){FAB=false;novoAs=true;lista();$('#fa-t').focus();}
 else if(a==='hist')abreHist(!hAb);
 else if(a==='dica')usaDica();
 else if(a==='novac'){FAB=false;let n=ASS.find(x=>x.nova);if(!n)ASS.push(n={k:'c'+(++seq),n:'Nova conversa',h:1,dia:'Hoje',nova:1});trocar(n.k);$('#q').focus({preventScroll:true});}
 else if(a==='tiraas'){const k=as;ASS.splice(ASS.findIndex(x=>x.k===k),1);CHAT.forEach(c=>{if(c.as===k)c.as='tudo';});trocar('tudo');diz('Canal apagado.');}
});
document.addEventListener('input',e=>{if(e.target.id==='q')rasc=e.target.value;if(e.target.id==='bh'){bus=e.target.value;lista();}});
document.addEventListener('change',e=>{const x=e.target,s=x.dataset;
 if(s.abasel!==undefined){const y=AB()[+x.value];if(y)abrir(y.pn,y.sub);}
 if(s.pode!==undefined){PV[+s.pode]=+x.value;painel();$(\`[data-pode="\${s.pode}"]\`).focus();}
 if(s.qr!==undefined){QR[+s.qr]=+x.value;painel();$(\`[data-qr="\${s.qr}"]\`).focus();}
 if(s.av!==undefined){AV[+s.av][1]=x.checked;painel();$(\`[data-av="\${s.av}"]\`).focus();}
 if(s.pausa!==undefined){pausa=!x.checked;tudo();$('[data-pausa]').focus();}
 if(s.dest!==undefined){const d=DEC[atual],n=+x.value;if($('#txt'))d.m=$('#txt').value;if(d.nome)d.m=d.m.replace(d.nome[d.dx],d.nome[n]);d.dx=n;conversa();$('[data-dest]').focus({preventScroll:true});}
 if(s.lt!==undefined){const n=$$('[data-lt]:checked').length,b=$('[data-a=lotesim]');b.textContent=n?'Aprovar '+pl(n,'mensagem','mensagens'):'Escolha ao menos uma';b.disabled=!n;}});
document.addEventListener('submit',e=>{e.preventDefault();const f=e.target,g=n=>f.elements[n].value.trim(),t=$(\`#\${f.id}-t\`)?.value.trim();
 if(f.id==='f'){const q=$('#q').value.trim();if(q){perguntar(q);$('#q').focus({preventScroll:true});}}
 else if(f.id==='fa'){if(t){const x={t,es:'trab'};PED.unshift(x);novoAs=false;lista();diz('Tarefa aberta. A Jana está pesquisando.');setTimeout(()=>{x.res=pesquisa(t);x.es='pronta';lista();diz('A Jana terminou a conferência.');},2500);}}
 else if(f.id==='ft'&&t){nova(t,'Comecei agora',['Entender o pedido','Ler os dados da empresa','Trazer o resultado']);topo();painel();$('#ft-t').focus();diz('Comecei.');}
 else if(f.id==='fo'&&t){const x=TAR[sub.split('|')[1]],i=x.d.findIndex(p=>p[0]!==1);x.d.splice(i<0?x.d.length:i,0,[1,'Você orientou: '+t]);painel();$('#fo-t').focus();diz('Anotado.');}
 else if(f.id==='fr'&&t){const i=+sub.split('|')[1];DEC[i].n.push(t);fala({eu:t},{j:\`Anotei em "\${DEC[i].t}". Nada sai sem o seu sim.\`});tudo();$('#th').scrollTop=$$('.m.eu').pop().offsetTop-12;$('#fr-t').focus();diz('Anotado na tarefa.');}
 else if(f.id==='fd'&&t){const D=DOCS[sub.split('|')[1]];nova('Mudar o arquivo: '+t,esc(D.t),['Entender o pedido','Mudar o arquivo','Avisar você']);fala({j:'Vou mudar o arquivo e aviso quando ficar pronto.'});sub=null;pn='tarefas';tudo();}
 else if(f.id==='fc'){CLI.push([g('c'),g('r')]);painel();$('#fc .cp').focus();}
 else if(f.dataset.fmem){MEM[f.dataset.fmem]=g('m');memEd=-1;painel(true);}
 else if(f.dataset.fm){const al=parseInt(g('al').replace(/\\D/g,''),10);if(!al)return f.elements.al.focus();const m=M[f.dataset.fm];if(m)Object.assign(m,{n:g('n'),u:g('u'),al});else M.push({n:g('n'),u:g('u'),al,at:0});mEd=-1;painel(true);}});
/* divisor da lista ([W] 2026-12-30: "coloque split"): arrastar muda a largura, setas no teclado também, duplo clique volta ao padrão; a largura fica guardada */
{const sp=$('#sp'),poe=v=>{LW=Math.round(Math.min(480,Math.max(200,v)));sp.setAttribute('aria-valuenow',LW);try{localStorage.setItem('jana.lista',LW)}catch{}lista();};sp.setAttribute('aria-valuemin',200);sp.setAttribute('aria-valuemax',480);sp.setAttribute('aria-valuenow',LW);
 sp.addEventListener('pointerdown',e=>{if(e.button)return;e.preventDefault();sp.setPointerCapture(e.pointerId);sp.classList.add('puxa');});
 sp.addEventListener('pointermove',e=>{if(sp.classList.contains('puxa'))poe(e.clientX-$('#hs').getBoundingClientRect().left);});
 ['pointerup','pointercancel'].forEach(k=>sp.addEventListener(k,()=>sp.classList.remove('puxa')));
 sp.addEventListener('dblclick',()=>poe(248));
 sp.addEventListener('keydown',e=>{const p={ArrowLeft:-16,ArrowRight:16}[e.key];if(p){e.preventDefault();e.stopPropagation();poe(LW+p);}else if(e.key==='Home'){e.preventDefault();poe(200);}else if(e.key==='End'){e.preventDefault();poe(480);}});}
/* o popup do filtro fecha ao clicar fora dele */
document.addEventListener('click',e=>{if(FAB&&!e.composedPath().some(n=>n.classList?.contains('lb'))){FAB=false;lista();}});
document.addEventListener('keydown',e=>{const x=e.target;
 if(e.key==='Tab'&&x.id==='q'&&!e.shiftKey&&!e.ctrlKey&&!e.altKey&&!e.metaKey&&!e.isComposing&&usaDica()){e.preventDefault();return;}
 if(e.key==='Escape'){if(FAB){const v=FAB==='n'?'novo':'filab';FAB=false;lista();$('[data-a='+v+']')?.focus();}else if(novoAs){novoAs=false;lista();$('[data-a=novo]').focus();}else if(hAb&&cobre())abreHist(false);else if(menu){menu=false;conversa();$('[data-a=mais]').focus();}else if(sub)$('[data-a=sobe]').click();else if(pn)$('[data-a=fecha]').click();return;}
 /* atalhos: só com Alt+Shift, para não roubar a digitação; Tarefas só para o dono */
 if(e.altKey&&e.shiftKey){const k={KeyT:'tarefas',KeyA:'ajustes',KeyC:'conv'}[e.code];if(k){e.preventDefault();if(k==='conv')abreHist(!hAb);else if(pn===k&&!sub)$('[data-a=fecha]').click();else abrir(k);return;}}
 if(x.closest?.('#lado,#hs'))return;
 if(e.ctrlKey&&e.key==='Enter'&&x.id!=='q'&&$('[data-a=sim]')){e.preventDefault();aprovar();}});
const rota=()=>{const k=location.hash.slice(1);pn=k==='metas'||LADO.some(l=>l[0]===k)?k:'';sub=null;tudo();};
window.addEventListener('hashchange',rota);
/* a lista que estava ao lado não tapa a conversa quando a tela encolhe; ela volta quando cabe de novo */
let cobria=cobre(),guardado=false;
const listaGuardada=()=>{try{return !!localStorage.getItem('jana.conversas')}catch{return false}};
new ResizeObserver(()=>{if(!$('.main').clientWidth)return;const c=cobre();if(c!==cobria)hAb=!c&&listaGuardada();lista();if(c===cobria)return;cobria=c;
 if(c&&pn==='tarefas'&&!sub&&!$('#lado').contains(document.activeElement)){guardado=true;pn='';topo();painel();}
 else if(!c&&guardado){guardado=false;if(!pn){pn='tarefas';topo();painel();}}}).observe($('.main'));
/* ---- divisa ajustável: parte do painel na largura da tela, guardada neste navegador ---- */
const corpo=$('.corpo'),dv=$('#divisa'),emTela=()=>!!$('#lado iframe.tl'),chaveDiv=()=>emTela()?'jana.divisa.tela':'jana.divisa';
const divide=(v,grava)=>{const w=corpo.clientWidth;if(v&&w)v=Math.min(Math.max(v,300/w),Math.max(300/w,1-(360+(parseInt(corpo.style.getPropertyValue('--hs'))||0))/w));
 corpo.classList.toggle('medida',!!v);if(v){corpo.style.setProperty('--div',(v*100).toFixed(2)+'%');dv.setAttribute('aria-valuenow',Math.round(v*100));}else{corpo.style.removeProperty('--div');dv.removeAttribute('aria-valuenow');}
 if(grava)try{v?localStorage.setItem(chaveDiv(),v.toFixed(4)):localStorage.removeItem(chaveDiv())}catch{}};
let divDe='';const aplicaDiv=()=>{const m=chaveDiv();if(m===divDe)return;divDe=m;let v=0;try{v=+localStorage.getItem(m)||0}catch{}if(!(v>0&&v<1))v=0;if(!v&&emTela())v=1;divide(v,0);};
const parte=()=>$('#lado').offsetWidth/corpo.clientWidth;
let puxou=0;
dv.addEventListener('pointerdown',e=>{if(e.button)return;e.preventDefault();dv.focus({preventScroll:true});dv.setPointerCapture(e.pointerId);corpo.classList.add('puxa');puxou=0;});
dv.addEventListener('pointermove',e=>{if(!corpo.classList.contains('puxa'))return;puxou=1;const r=corpo.getBoundingClientRect();divide((r.right-e.clientX)/r.width);});
dv.addEventListener('lostpointercapture',()=>{corpo.classList.remove('puxa');if(puxou)divide(parte(),1);});
dv.addEventListener('dblclick',()=>divide(0,1));
dv.addEventListener('keydown',e=>{const p={ArrowLeft:.02,ArrowRight:-.02}[e.key];if(p){e.preventDefault();e.stopPropagation();corpo.classList.add('puxa');divide(parte()+p,1);parte();corpo.classList.remove('puxa');}else if(e.key==='Home'){e.preventDefault();divide(0,1);}});
aplicaDiv();
$('#abh').innerHTML=ic(REV);hAb=!cobre()&&listaGuardada();
/* Plano: nesta prévia o clique só troca o estado mostrado (sem Pro / com Pro) */
/* trocar de visão (protótipo) e pegar de volta uma tarefa da equipe */
document.addEventListener('click',e=>{const v=e.target.closest('[data-vis]'),t=e.target.closest('[data-meu]');if(!v&&!t)return;e.stopPropagation();recolhe=false;modo='';if(v){VIS=+v.dataset.vis;as='tudo';pn='';sub=null;tudo(true);return;}const d=DEC[+t.dataset.meu];d.meu=1;atual=d.id;praConversa();tudo(true);},true);
document.addEventListener('change',e=>{const x=e.target.closest('[data-avr]');if(!x)return;AVR[+x.dataset.avr][1]=x.checked;painel();$(\`[data-avr="\${x.dataset.avr}"]\`).focus();});
document.addEventListener('click',e=>{const b=e.target.closest('[data-plano]');if(!b)return;e.stopPropagation();PLANO=b.dataset.plano;PROCMP=0;pn='ajustes';sub=null;tudo();},true);
document.documentElement.lang='pt-BR';
rota();
/* Chamados abre este canal direto (window.abrirCanalDaJana, no fim do arquivo) */
window.addEventListener('oi:jana-canal',e=>trocar(e.detail));
if(window.__janaCanal){trocar(window.__janaCanal);window.__janaCanal=null;}
DEC[2].s='depois';DEC[2].dp='Daqui a uma semana';CHAT.push({ids:[2],dp:'Daqui a uma semana',n:++seq,vis:VIS,as:'est'});
chamados();a0=1;window.addEventListener('oi:chamados',()=>{chamados();lista();if(assunto(as)?.ch)conversa();});
atual=abertas()[0].id;conversa();topo();
termina(TAR[1],25000);
ligarVoz().catch(()=>{});
}
</script>`;
// jana-unica-page.jsx — a Jana em tela única dentro do shell, aberta pelo item "Jana" do menu.
// A tela é a string acima (window.JANA_TELA_UNICA_HTML), escrita a partir da linha 1 para que "linha N" do
// protótipo seja a linha N deste arquivo. Era o jana-tela-unica.html, apagado em 2026-12-18 por decisão [W]:
// a âncora da tela única é a Jana dentro do sistema (ADR 0438, fonte única). Aqui ela é montada numa
// shadow root pelo montador de prototipo-html-page.jsx.
//   · o menu lateral do HTML solto some: aqui quem manda é o menu do sistema;
//   · a tela fica viva ao trocar de rota (a conversa não recomeça quando a pessoa volta);
//   · o número de decisões esperando vai para o contador do item "Jana" no menu.
// A versão em abas (como está no sistema hoje) segue na rota "chat", fora do menu.
(() => {
const { useEffect, useRef, useState } = React;
const CSS = `:host{height:100%;position:relative;overflow:hidden}.sb{display:none!important}.app{grid-template-columns:minmax(0,1fr)!important}
/* até 768px o botão do menu do sistema fica sobre o canto esquerdo */
@media(max-width:768px){.top{padding-left:58px}.av{display:none}}`;
let no = null;
window.abrirCanalDaJana = (canal) => {
  if (no) window.dispatchEvent(new CustomEvent("oi:jana-canal", { detail: canal })); else window.__janaCanal = canal;
  if (window.__go) window.__go("jana-unica");
};

function avisarMenu(root) {
  const b = root.getElementById("nsb");
  if (!b) return;
  const manda = () => window.dispatchEvent(new CustomEvent("oi:jana-decisoes", { detail: parseInt(b.textContent, 10) || 0 }));
  new MutationObserver(manda).observe(b, { childList: true, characterData: true, subtree: true });
  manda();
}

function JanaUnicaPage() {
  const caixa = useRef(null);
  const [erro, setErro] = useState("");
  useEffect(() => {
    let vivo = true;
    const tema = () => no && no.setAttribute("data-theme", document.documentElement.dataset.theme || "dark");
    const mo = new MutationObserver(tema);
    mo.observe(document.documentElement, { attributes: true, attributeFilter: ["data-theme"] });
    const por = () => { if (!vivo || !caixa.current) return; tema(); caixa.current.appendChild(no); };
    const abrir = async () => {
      if (!no) {
        const texto = window.JANA_TELA_UNICA_HTML;
        if (!texto) throw new Error("a tela da Jana não carregou");
        if (no) return por();
        const novo = document.createElement("div");
        novo.style.height = "100%";
        if (vivo && caixa.current) caixa.current.appendChild(novo);
        no = novo;
        avisarMenu(window.montarProtoHtml(novo, texto, { css: CSS, eventosNaRaiz: true }));
      }
      por();
    };
    abrir().catch((e) => { no = null; if (vivo) setErro(e.message); });
    return () => { vivo = false; mo.disconnect(); };
  }, []);
  return (
    <div data-screen-label="Jana — tela única" style={{ height: "100%", overflow: "hidden" }}>
      {erro && <div className="proto-html-erro" role="alert">Não abriu a tela da Jana: {erro}</div>}
      <div ref={caixa} style={{ height: "100%" }} />
    </div>);
}
window.JanaUnicaPage = JanaUnicaPage;
})();
