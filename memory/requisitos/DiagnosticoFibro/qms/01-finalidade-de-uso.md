# 01 — Finalidade de uso

> Documento do sistema de qualidade · versão 0.1 · status: rascunho · dono: [W] · fonte: ADR 0458 (D2,
> D6, contexto §6). A frase do uso pretendido é fixa: mudá-la é mudança T4 (nova notificação ou registro).

## 1. Uso pretendido (texto fixo, igual ao D2 da ADR 0458)

> *Software que, a partir de respostas a questionários e da confirmação item a item pelo médico, calcula
> o índice de dor generalizada (WPI), a escala de gravidade dos sintomas (SSS) e a verificação dos
> critérios do American College of Rheumatology 2016 (Wolfe et al., 2016) para fibromialgia em adultos,
> exibindo o cálculo completo. Não emite diagnóstico; a decisão diagnóstica é exclusiva do médico.*

Classe de risco provável na Anvisa: II (notificação). Enquadramento final: [A DEFINIR COM A
CONSULTORIA] e consulta de enquadramento à Anvisa.

## 2. Usuários

| Usuário | O que faz | Observação |
| --- | --- | --- |
| Médico | confirma ou corrige cada item, registra diferenciais, assina | único usuário que produz resultado válido |
| Paciente adulto | responde o questionário antes da consulta | só **pré-preenche**; não vê o resultado |
| Equipe da clínica | agenda, envia o questionário | não confirma nem assina |

Requisitos de formação do médico (especialidade, treinamento no ACR 2016): [A DEFINIR COM A
CONSULTORIA].

## 3. População

Adultos com dor crônica em que o médico considera fibromialgia. Crianças e adolescentes estão fora (D6).
Idade mínima exata: [A DEFINIR COM A CONSULTORIA].

## 4. Ambiente de uso

Consultório ou serviço de saúde, pelo navegador, no login do médico, dentro da plataforma oimpresso
(multi-tenant, ADR 0093). Em modo pesquisa, só em centros com estudo aprovado pelo CEP e faixa "USO
INVESTIGACIONAL" (D4). Requisitos mínimos de infraestrutura descritos de forma genérica (D5).

## 5. Regras que decorrem do uso pretendido

- O questionário do paciente só pré-preenche; o médico confirma ou corrige cada item.
- O médico registra se considerou os diagnósticos diferenciais (artrite reumatoide, lúpus,
  hipotireoidismo e outros) antes de assinar.
- Nada vai ao prontuário nem ao paciente sem a assinatura do médico.
- A tela mostra a conta inteira (WPI, SSS, regiões, duração), os limites do critério e a versão do cálculo.
- Texto do produto e do marketing: "apoio à verificação dos critérios do ACR 2016; a decisão é do
  médico". Proibido "diagnostica", "detecta fibromialgia" ou equivalente.

## 6. Limites e contraindicações (vão para a tela e para as instruções de uso)

- **O autorrelato não vale sozinho.** O artigo do ACR 2016 (Wolfe et al. 2016, *Semin Arthritis Rheum*
  46:319) diz que a versão de autorrelato não serve para diagnóstico individual, só para pesquisa. Por
  isso o médico confirma item a item.
- **Desempenho medido em outro estudo:** validação independente com 732 pacientes, sensibilidade 78% e
  especificidade 90,5% (Salaffi 2020). Os números do produto vêm do estudo de validação (D9) e
  substituem estes quando existirem.
- **Falso positivo em doenças inflamatórias:** no critério modificado de 2011 por autorrelato, 21,1% dos
  pacientes com artrite reumatoide e 36,7% dos com lúpus o preenchem (Wolfe 2011). Não há número
  equivalente medido para o ACR 2016. O cálculo não distingue fibromialgia concomitante de outra doença.
- **Concordância com o médico** é moderada a fraca, menor na atenção primária.
- **Diferenciais:** a SBR (Heymann 2017) diz que fibromialgia não é diagnóstico de exclusão, mas os
  diferenciais devem ser considerados.
- Contraindicações formais: [A DEFINIR COM A CONSULTORIA].

## 7. O que o produto NÃO faz

- Não emite diagnóstico nem sugere diagnóstico.
- Não usa IA (a IA é produto separado, etapa 2, D10).
- Não mostra resultado ao paciente.
- Não decide sem a confirmação do médico.
- Não trata outras doenças (lúpus, artrite) nem crianças.
- Não usa outro critério (ACR 2010/2011, AAPT 2019) nem limiar diferente.
- Não pontua a matriz IFBr-M nem marca a conclusão do laudo biopsicossocial (D13).
- Não é vendido nem anunciado antes da notificação.

## Pendências

- Licença dos itens do ACR 2016 para uso em software: a conferir (riscos da ADR 0458).
- Redação final para a notificação, "por função, não por forma" (D5): [A DEFINIR COM A CONSULTORIA].
