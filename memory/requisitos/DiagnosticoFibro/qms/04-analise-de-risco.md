# 04 — Análise de risco inicial

> Documento do sistema de qualidade · versão 0.1 · status: rascunho · dono: [W] · fonte: ADR 0458 (D2–D9).
> Lista inicial, antes de existir o código do núcleo. Probabilidade, severidade e risco residual ficam
> [A AVALIAR] até o critério do [plano de risco](03-plano-de-gestao-de-risco.md) ser definido com a
> consultoria.

| ID | Perigo / situação perigosa | Causa provável | Efeito possível | Controle previsto na ADR 0458 | Risco residual |
| --- | --- | --- | --- | --- | --- |
| PERIGO-01 | Cálculo errado de WPI, SSS ou critério | defeito no código, mudança sem querer em limiar ou mapa de áreas | rótulo indevido ou diagnóstico atrasado | núcleo puro e pequeno (D3); suíte `DfibCasosReferenciaTest` com saída idêntica (D5); versão semântica; conta inteira na tela (D2) | [A AVALIAR] |
| PERIGO-02 | Item mal confirmado pelo médico | médico aceita o pré-preenchimento sem revisar (viés de automação); tela confusa | resultado baseado em autorrelato, que não vale para diagnóstico individual | confirmação item a item obrigatória (D2); validação de usabilidade somativa IEC 62366-1 quando T2 tocar o fluxo (D5) | [A AVALIAR] |
| PERIGO-03 | Resultado chega ao paciente ou ao prontuário sem assinatura | falha de fluxo, integração ou PDF gerado antes da assinatura | paciente se rotula sozinho; decisão sem médico | regra "nada sai sem assinatura" (D2); registro auditável da decisão (D8); D6 reabre se mudar | [A AVALIAR] |
| PERIGO-04 | Uso fora do modo permitido | empresa usa em produção sem notificação, ou fora do protocolo em pesquisa | uso irregular; dado de pesquisa contaminado | três modos com recusa automática se faltar condição (D4); faixa "USO INVESTIGACIONAL"; ativação só por superadmin | [A AVALIAR] |
| PERIGO-05 | Falso positivo em artrite reumatoide, lúpus e outras | limite do próprio critério (21,1% AR e 36,7% lúpus no critério de 2011 por autorrelato, Wolfe 2011) | outra doença deixa de ser investigada | registro obrigatório dos diferenciais antes de assinar (D2); limites na tela e nas instruções (D2, D9); estudo de validação (D9) | [A AVALIAR] |
| PERIGO-06 | Versão errada do núcleo em produção | deploy de versão não liberada; mudança clínica sem MAJOR | resultado não validado usado em paciente | `Config/regulado.php` lista versões liberadas e o sistema recusa as outras (D4); versão e commit gravados a cada uso (D8); gate `dfib-dispositivo-gate` (D5) | [A AVALIAR] |
| PERIGO-07 | Acesso ou mistura de dados de outro tenant | falha de escopo `business_id` | vazamento de dado de saúde; decisão sobre paciente errado | isolamento multi-tenant (ADR 0093); registro auditável por empresa (D8) | [A AVALIAR] |
| PERIGO-08 | Código fora do módulo chama o núcleo | atalho de outro módulo (ex.: Fisio) | resultado sem confirmação nem registro | teste de arquitetura que só permite o adaptador do módulo (D3); Fisio sem cálculo em produção (D7) | [A AVALIAR] |
| PERIGO-09 | Mudança de dependência visual altera a exibição | atualização de design system ou biblioteca | conta mostrada errada ou incompleta | dependências visuais congeladas; mudança passa pelo gate como se fosse do núcleo (D3) | [A AVALIAR] |
| PERIGO-10 | Texto ou marketing dá a entender diagnóstico | redação errada ("diagnostica", "detecta") | uso fora da finalidade; enquadramento muda | texto fixo do D2 e proibição de termos; revisão de rotulagem | [A AVALIAR] |
| PERIGO-11 | Registro auditável perdido ou alterado | falha de banco; edição indevida | sem rastreabilidade para vigilância e auditoria | tabelas só de inclusão (D8) | [A AVALIAR] |

## Pendências

- Escalas e matriz: [A DEFINIR COM A CONSULTORIA].
- Revisão clínica dos perigos pelo reumatologista do estudo.
- Ligar cada controle a um `RQ-SW-DFIB-NNN` e a um teste quando o código existir.
- Risco geral residual e decisão de aceitação por [W].
