---
id: modules-nucleopaciente-pages-nucleopaciente-public-app-casos
casos: NucleoPaciente · App do paciente · /paciente/{token}
irmaos: App.charter.md (lei) · App.tsx (tela) · precedente Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.casos.md
tecnica: Caso de uso = narrativa do paciente + critério de aceite verificável (Dado/Quando/Então)
por_que: a página é pública e reúne dado de saúde de várias profissões. Sem PIN é força bruta; sem consentimento é LGPD; token que abra paciente de outra empresa é vazamento Tier 0.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — AppDoPacienteContratoTest entra na lane Verticais (MySQL) neste PR; o veredito por UC vem do manifesto da lane."
related_us: [US-NP-015]
---

# Casos de Uso & Aceite — NucleoPaciente · App do paciente (`/paciente/{token}`)

> **Âncora:** ADR 0485 D4 e ADR 0437 §5 a §7 (casca do portal do Fisio). Os UCs não derivam do `.tsx`.
>
> **2026-12-08:** a Minha conta passou a mostrar o horário de cada lembrete ligado (lista de meia em meia hora, de 07:00 a 21:30). O caso é o UC-AMB-77 / UC-AACONTA-04, em `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md`, testado no `HojeDoAssociadoNoAppContratoTest`. Os UCs deste arquivo foram relidos e não mudam.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-NPA-01 | link inválido: estado vazio, sem dado | must | `AppDoPacienteContratoTest` |
| UC-NPA-02 | link válido pede PIN e não mostra nada | must | `AppDoPacienteContratoTest` |
| UC-NPA-03 | sem teleatendimento, nada de cuidados nem consultas | must | `AppDoPacienteContratoTest` |
| UC-NPA-04 | início junta cartões e consultas de todas as agendas, em ordem | must | `AppDoPacienteContratoTest` |
| UC-NPA-05 | paciente sem ficha no Fisio entra, sem o cartão da Fisioterapia | must | `AppDoPacienteContratoTest` |
| UC-NPA-06 | consentimento do app vale no Fisio; revogar desliga nos dois | must | `AppDoPacienteContratoTest` |
| UC-NPA-07 | `/fisio/p/{token}` sem ficha leva ao app do núcleo | must | `AppDoPacienteContratoTest` |
| UC-NPA-08 | Tier 0: token de uma empresa não abre paciente de outra | must | `AppDoPacienteContratoTest` |
| UC-NPA-09 | associada vê o cartão da associação (origem e linhas), depois das consultas | must | `CartaoDaAssociacaoNoAppContratoTest` |
| UC-NPA-10 | app instalável com a marca do endereço (VivaFibro no vivafibro.com.br) | must | `AppInstalavelContratoTest` |
| UC-NPA-11 | o app da Play abre em `/paciente`: volta ao último link do aparelho ou pede o link | must | `AppInstalavelContratoTest` |

## Casos

- **UC-NPA-01** — Dado um link adulterado, expirado ou revogado, quando o paciente abre, então vê "Link inválido" e nenhum dado (nem o nome da clínica). Status: 🧪 sem veredito.
- **UC-NPA-02** — Dado um link válido, quando o paciente abre sem ter digitado o PIN, então a tela pede o PIN e não traz nome, consultas nem cartões. Status: 🧪 sem veredito.
- **UC-NPA-03** — Dado o PIN certo e nenhum consentimento de teleatendimento, quando abre, então só aparece o termo; cuidados e consultas não vêm. O termo não vem marcado, e quem segue sem autorizar vê o contato da clínica (`tests/js/app-paciente-consentimento.test.tsx`). Status: 🧪 sem veredito.
- **UC-NPA-04** — Dado um paciente com ficha no Fisio, uma sessão marcada na Fisio e uma consulta da recepção, quando entra, então vê o cartão "Fisioterapia" e as duas consultas, da mais próxima para a mais distante. Status: 🧪 sem veredito.
- **UC-NPA-05** — Dado um paciente do núcleo sem ficha no Fisio, quando entra, então o app abre sem o cartão da Fisioterapia. Status: 🧪 sem veredito.
- **UC-NPA-06** — Dado o consentimento dado no app, quando a fisio consulta, então vale também no Fisio; revogado pelo app, deixa de valer nos dois e o app volta a pedir o termo. Status: 🧪 sem veredito.
- **UC-NPA-07** — Dado um link de paciente sem ficha no Fisio, quando ele abre `/fisio/p/{token}`, então vai para `/paciente/{token}`; com ficha, continua no portal do Fisio. Status: 🧪 sem veredito.
- **UC-NPA-09** — Dada uma associada ativa que entrou pelo link do núcleo (ADR 0488), quando chega ao início, então vê primeiro as consultas e depois o cartão "<associação> · associação" com carteirinha, mensalidade (em aberto vira alerta) e a próxima assembleia marcada para o portal; nunca dado de saúde. Quem não é associada, a desligada e a empresa sem o pacote não veem o cartão. Protótipo aprovado por [W] em 2026-12-04 (PR #11961). Status: 🧪 sem veredito.
- **UC-NPA-08** — Dado um token assinado da empresa 99 com o paciente trocado para um da 98, quando abre, então é link inválido; e o PIN aceito no link de uma empresa não destrava o da outra. Status: 🧪 sem veredito.
- **UC-NPA-10** — Dado o link do app aberto no vivafibro.com.br, quando a pessoa usa "Adicionar à tela de início" (iPhone) ou "Instalar app" (Android), então o app aparece como "VivaFibro" com o símbolo da VivaFibro e abre no próprio link; a Carteira (`/associacoes/m/{token}`) é o mesmo app. Em outro endereço fica o nome neutro "Minha saúde". O manifesto é público e não diz de quem é o link. Pedido [W] 2026-12-05. Status: 🧪 sem veredito.
- **UC-NPA-11** — Dado o app VivaFibro instalado pela Google Play, quando a pessoa toca no ícone, então abre `/paciente` (sem token, sem banco, sem dado): se este aparelho já abriu um link válido, volta direto a ele; senão, pede para tocar no link recebido pelo WhatsApp. Link inválido apaga o link guardado. Pedido [W] 2026-12-05. Status: 🧪 sem veredito.
