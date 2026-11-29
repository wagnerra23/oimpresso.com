# 05 — Lista de SOUP (software de terceiros)

> Documento do sistema de qualidade · versão 0.1 · status: rascunho · dono: [W] · fonte: ADR 0458 (D3,
> D5). Versões lidas em 2026-11-28 de `composer.json`/`composer.lock` e `package.json`/`package-lock.json`.
> Base: o que o cálculo atual usa (`Modules/Fisio/Services/Questionarios/PontuacaoQuestionario.php` e
> `Modules/Fisio/Resources/js/Pages/Fisio/_components/Questionarios.tsx`). Revisar quando o núcleo
> existir em `Modules/DiagnosticoFibro/`.

## Núcleo de cálculo (`Core/`)

O cálculo atual não importa nenhuma biblioteca: só usa classes do próprio namespace (`CatalogoQuestionarios`,
`RespostaInvalidaException`). Ao migrar, o Core deve continuar PHP puro.

| SOUP | Versão | Finalidade | Risco / observação |
| --- | --- | --- | --- |
| PHP | `^8.3` no `composer.json` (stack canônica: 8.4); versão exata de produção [A CONFIRMAR] | executar o cálculo | aritmética inteira e comparação; mudança de versão menor é T1 com suíte de referência |

## Adaptador do módulo (fora do Core, mas chama o Core)

| SOUP | Versão (lock) | Finalidade | Risco / observação |
| --- | --- | --- | --- |
| laravel/framework | v13.22.0 (`^13.0`) | rotas, validação, banco do registro auditável | falha de escopo multi-tenant ou de gravação (PERIGO-07, PERIGO-11) |
| inertiajs/inertia-laravel | v3.0.6 (`^3.0`) | entregar dados à tela | prop errada ou ausente na tela |

Se o adaptador entra no escopo de SOUP do dispositivo: [A DEFINIR COM A CONSULTORIA].

## Componente de exibição (`Resources/js/Regulado/`)

| SOUP | Versão (lock) | Finalidade | Risco / observação |
| --- | --- | --- | --- |
| react / react-dom | 19.2.5 (`^19.0.0`) | renderizar a conta | exibição errada (PERIGO-09) |
| @inertiajs/react | 3.0.3 | formulário e envio da confirmação | envio incompleto da confirmação |
| typescript | 5.9.3 | tipagem (só build) | baixo; não roda em produção |
| vite | 6.4.2 | build | bundle desatualizado em produção |
| tailwindcss | 4.2.4 | estilo | texto ou valor ocultado por CSS |
| @radix-ui/react-checkbox | 1.3.3 | caixa de confirmação de item | estado marcado errado |
| @radix-ui/react-select | 2.2.6 | seleção de valores 0–3 | valor selecionado errado |
| @radix-ui/react-label | 2.1.8 | rótulos | baixo |
| @radix-ui/react-toggle-group (via radix-ui 1.4.3) | 1.1.11 | escolha do valor confirmado e da decisão (`Segmented`) | valor escolhido errado (CR-DFIB-0002) |
| @radix-ui/react-slot | 1.2.4 | composição de componentes | baixo |
| class-variance-authority | 0.7.1 | variantes visuais | baixo |
| tailwind-merge | 2.6.1 | combinação de classes | baixo |
| clsx | 2.1.1 | combinação de classes (via `@/Lib/utils`) | baixo (CR-DFIB-0003) |
| zod | 3.25.76 | validação no navegador, se usada | uso ainda não confirmado no componente |

Componentes do design system usados hoje (`@/Components/ui/*`: badge, button, checkbox, form-section,
input, label, segmented, select, SafeSelectItem, textarea — os do `ConfirmacaoItens.tsx` desde o CR-DFIB-0002) são código próprio, não SOUP, mas entram no congelamento do D3.

## Regras

- Atualizar uma SOUP do núcleo ou do componente regulado passa pelo envelope (06): suíte de referência
  verde, esta lista atualizada, anomalias conhecidas da nova versão revisadas.
- Requisitos de funcionamento e anomalias conhecidas por SOUP (exigência da classe B): [A DEFINIR COM A
  CONSULTORIA].
- Versões fixas para o componente regulado: desde o CR-DFIB-0003, a lista
  `Modules/DiagnosticoFibro/Resources/js/Regulado/DEPENDENCIAS-CONGELADAS.txt` fixa a versão de cada pacote
  que o componente alcança e o `DfibDependenciasCongeladasTest` a confere contra o `package-lock.json`. O
  `package.json` segue com `^`; tirar o `^` continua decisão pendente.
