# 06 — Envelope de mudanças

> Documento do sistema de qualidade · versão 0.1 · status: rascunho · dono: [W] · fonte: ADR 0458 (D5,
> D6). A tabela é a do D5; ela prevalece sobre propostas anteriores da sessão de arquitetura.
> Ressalva: no Brasil não há plano de mudanças pré-aprovado (PCCP). Este envelope é controle interno do
> sistema de qualidade; a consultoria revisa a classificação, e a Anvisa pode revisar depois.

## 1. Tipos de mudança (ADR 0458 D5)

| Tipo | Exemplos | Regime | O que exige |
| --- | --- | --- | --- |
| T0 — fora do núcleo | tela de navegação, relatório, integração | não é o dispositivo | CI normal |
| T1 — manutenção do núcleo | correção de defeito, segurança, desempenho computacional, refatoração | não reportável | suíte de casos de referência com saída idêntica + registro de mudança |
| T2 — forma da exibição | layout, textos, cores, ordem, sem perder identidade | não reportável | o anterior; se tocar o fluxo de confirmação, nova validação de usabilidade (IEC 62366-1, somativa) |
| T3 — mudança clínica | novo item, outro critério, novo limiar, nova saída; mudança da alegação de desempenho | reportável: petição de implementação imediata | nova versão MAJOR, verificação e validação, petição antes de liberar |
| T4 — mudança de finalidade | ver D6 | nova notificação ou registro | nova avaliação completa |

**Sempre T4 (D6):** mudar uso pretendido ou população; outra doença; outro critério ou limiares; mostrar
resultado ao paciente; decidir sem confirmação do médico; IA sugerindo diagnóstico; IA que aprende em
produção.

Classificação de mudança de alegação de desempenho e lista final de alterações aceitas sem petição:
[A DEFINIR COM A CONSULTORIA].

## 2. Passo a passo para classificar um PR

1. **Tocou o núcleo?** Compare o diff com `Modules/DiagnosticoFibro/Core/`,
   `Modules/DiagnosticoFibro/Resources/js/Regulado/` e as dependências visuais congeladas. Não tocou →
   **T0**, fim.
2. **Mudou a finalidade, a população, o critério ou quem decide?** Sim → **T4**. Para; abre avaliação
   completa com [W] e a consultoria.
3. **Rode `DfibCasosReferenciaTest`.**
   - Saída idêntica em todos os casos → segue para o passo 4.
   - Saída diferente em algum caso → analise: se restaura o comportamento especificado (defeito), é
     **T1**, com o caso corrigido e justificado no registro; se muda critério, limiar ou saída
     especificada, é **T3**.
4. **A mudança é só de exibição** (layout, texto, cor, ordem)? → **T2**. Tocou o fluxo de confirmação
   item a item? → precisa de validação de usabilidade somativa antes de liberar.
   Senão → **T1**.
5. **Versão do núcleo:** T3 → MAJOR; T1/T2 → MINOR ou PATCH. Critério exato entre MINOR e PATCH:
   [A DEFINIR].
6. **Revisão de risco:** responda no registro "algum perigo da análise (04) mudou?".
7. **Cobertura da suíte:** a mudança é exercitada por algum caso? Se não, acrescente caso antes do merge
   (a suíte só prova ausência de mudança nos casos que exercita).
8. **Registro:** crie `mudancas/CR-DFIB-NNNN.md` a partir do modelo da seção 3, com o número seguinte.
9. **Gate `dfib-dispositivo-gate`:** confere núcleo tocado → suíte verde + registro presente. Nasce
   advisory; vira required por decisão de [W].
10. **T3:** só libera depois da petição; T4 só depois da nova notificação ou registro.

## 3. Modelo de registro

Copie o bloco abaixo como `mudancas/CR-DFIB-NNNN.md` (próximo número livre), trocando `###` por `##`. Mudanças T0 não precisam de registro.

### Identificação

| Campo | Valor |
| --- | --- |
| Número | CR-DFIB-NNNN |
| Data | AAAA-MM-DD |
| Autor | [sigla] |
| PR | #NNNN |
| Commit | sha |
| Tipo | T1 / T2 / T3 / T4 |
| Versão do núcleo | antes `x.y.z` → depois `x.y.z` |

### O que muda

Descrição curta e arquivos do núcleo tocados.

### Justificativa

Por que a mudança é necessária (defeito, segurança, desempenho, exibição, mudança clínica).

### Classificação

- Tocou finalidade, população, critério ou quem decide? sim / não
- Resultado de `DfibCasosReferenciaTest`: idêntico / diferente (listar casos e explicar)
- Tocou o fluxo de confirmação item a item? sim / não → usabilidade somativa: feita / não se aplica
- Base regulatória do tipo: [A DEFINIR COM A CONSULTORIA] para T3/T4

### Verificação

- Run do CI com a suíte verde: link
- Casos novos acrescentados à suíte: lista ou "nenhum"
- Cobertura revista: sim / não

### Revisão de risco

- Algum perigo de `04-analise-de-risco.md` mudou? sim / não — qual e por quê
- Algum controle afetado? sim / não
- Risco residual: inalterado / reavaliado

### SOUP

- Alguma dependência do núcleo ou do componente regulado mudou? sim / não — atualizar `05-lista-soup.md`

### Aprovação

| Papel | Nome | Data |
| --- | --- | --- |
| Autor | | |
| Revisor | | |
| Aprovação ([W] ou responsável técnico) | | |

Para T3: número e data da petição. Para T4: número da nova notificação ou registro.
