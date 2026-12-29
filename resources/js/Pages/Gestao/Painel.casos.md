---
id: pages-gestao-painel-casos
casos: Gestão da clínica, da associação e do escritório
irmaos: Painel.charter.md (lei) · Painel.tsx (tela)
tecnica: Caso de uso = o que a pessoa precisa conseguir + critério de aceite que o teste confere
por_que: dinheiro cobrado duas vezes, prazo perdido ou prontuário aberto para quem não devia são prejuízo de verdade para a clínica, a associação e o escritório.
owner: wagner
last_run: "2026-12-28"
related_us: [US-ASSOC-060, US-ASSOC-061, US-ASSOC-062, US-CAPT-020, US-CLIN-010, US-CLIN-011, US-CLIN-012, US-CLIN-013, US-FISIO-120, US-JURIDICO-030, US-NUT-013]
---

# Casos de uso e aceite: gestão da clínica, da associação e do escritório

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane.**
>
> Todo caso roda na empresa 98, com a 99 de vizinha (ADR 0358), pessoas e processos inventados. Toda função nasce desligada.

# Clínica · `/clinica/gestao/*` · US-CLIN-010

## UC-CLIGES-01 · Tudo nasce desligado · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então tudo nasce desligado: atender não cobra, não baixa material e as telas de cada função dão 404.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-01`.
- **Status: 🧪**

## UC-CLIGES-02 · A agenda respeita expediente, férias, feriado nacional e feriado móvel · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então a agenda respeita expediente, férias, feriado nacional e feriado móvel.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-02`.
- **Status: 🧪**

## UC-CLIGES-03 · Série de sessões pula o que não cabe, completa a quantidade e cancela o resto · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então série de sessões pula o que não cabe, completa a quantidade e cancela o resto.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-03`.
- **Status: 🧪**

## UC-CLIGES-04 · A mesma sala não recebe duas consultas juntas, mesmo com profissionais diferentes · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então a mesma sala não recebe duas consultas juntas, mesmo com profissionais diferentes.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-04`.
- **Status: 🧪**

## UC-CLIGES-05 · Menor de idade só é marcado com responsável · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então menor de idade só é marcado com responsável.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-05`.
- **Status: 🧪**

## UC-CLIGES-06 · Consulta atendida cobra uma vez, recebe em partes e o clique repetido não recebe de novo · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então consulta atendida cobra uma vez, recebe em partes e o clique repetido não recebe de novo.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-06`.
- **Status: 🧪**

## UC-CLIGES-07 · Marcou errado · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então marcou errado: desfazer cancela a cobrança e atender de novo não cria a segunda.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-07`.
- **Status: 🧪**

## UC-CLIGES-08 · Falta sem aviso cobra pela regra; com aviso, não cobra; a agenda avisa quem falta muito · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então falta sem aviso cobra pela regra; com aviso, não cobra; a agenda avisa quem falta muito.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-08`.
- **Status: 🧪**

## UC-CLIGES-09 · Repasse sai do que foi recebido, consulta por consulta, e só paga depois de conferido · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então repasse sai do que foi recebido, consulta por consulta, e só paga depois de conferido.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-09`.
- **Status: 🧪**

## UC-CLIGES-10 · Convênio · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então convênio: autorização, guia, lote TISS, glosa, recurso e conciliação até o caixa.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-10`.
- **Status: 🧪**

## UC-CLIGES-11 · Vaga cancelada vai para o primeiro que aceitar; o segundo é avisado e segue na lista · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então vaga cancelada vai para o primeiro que aceitar; o segundo é avisado e segue na lista.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-11`.
- **Status: 🧪**

## UC-CLIGES-12 · Pesquisa · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então pesquisa: uma resposta por consulta, comentário cifrado e NPS certo.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-12`.
- **Status: 🧪**

## UC-CLIGES-13 · Vídeo · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então vídeo: sem aceitar o termo a sala não abre; aceite e entrada ficam gravados.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-13`.
- **Status: 🧪**

## UC-CLIGES-14 · Material · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então material: usa o lote que vence primeiro, nunca o vencido, e avisa o que faltou.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-14`.
- **Status: 🧪**

## UC-CLIGES-15 · Central · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então central: dois atendentes pegam pessoas diferentes e o tempo de resposta aparece.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-15`.
- **Status: 🧪**

## UC-CLIGES-16 · Números · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então números: ocupação, faltas, ativos e quem parou de vir, por unidade, sem prontuário para o gestor.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-16`.
- **Status: 🧪**

## UC-CLIGES-17 · Toda abertura de prontuário fica registrada e o banco não deixa apagar · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então toda abertura de prontuário fica registrada e o banco não deixa apagar.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-17`.
- **Status: 🧪**

## UC-CLIGES-18 · Pedido do titular tem prazo de 15 dias, aparece atrasado e guarda a resposta · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então pedido do titular tem prazo de 15 dias, aparece atrasado e guarda a resposta.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-18`.
- **Status: 🧪**

## UC-CLIGES-19 · Modelo entra na ficha; mudar o modelo não muda o que já foi escrito · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então modelo entra na ficha; mudar o modelo não muda o que já foi escrito.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-19`.
- **Status: 🧪**

## UC-CLIGES-20 · Rascunho por IA · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então rascunho por IA: nome, CPF e telefone não saem, passa pelo limite e não grava no prontuário. **E:** se a IA não responder, a pessoa lê "A IA não respondeu agora" e pode tentar de novo; nada muda e o uso não conta.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-20`.
- **Status: 🧪**

## UC-CLIGES-21 · Importar · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então importar: a prévia não grava, repetir o arquivo não duplica e linha ruim é apontada.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-21`.
- **Status: 🧪**

## UC-CLIGES-22 · Recepção não vê números nem repasse, e outra clínica não mexe em nada desta · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então recepção não vê números nem repasse, e outra clínica não mexe em nada desta.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-22`.
- **Status: 🧪**

## UC-CLIGES-23 · Leitura do retorno do convênio recusa linha torta e guia repetida · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então leitura do retorno do convênio recusa linha torta e guia repetida.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-23`.
- **Status: 🧪**

## UC-CLIGES-24 · O mesmo paciente em duas janelas · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então o mesmo paciente em duas janelas: a segunda não apaga o rascunho da primeira, nem depois de registrado.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-24`.
- **Status: 🧪**

## UC-CLIGES-25 · A lista de pacientes tem página · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então a lista de pacientes tem página: ninguém some depois do limite, e a agenda abre com quem está fora da lista.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-25`.
- **Status: 🧪**

## UC-CLIGES-26 · Remarcar e cancelar guardam quem fez, quando, o motivo e o horário de antes · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então remarcar e cancelar guardam quem fez, quando, o motivo e o horário de antes.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-26`.
- **Status: 🧪**

## UC-CLIGES-27 · Com cem vezes mais pacientes e consultas, a lista, a agenda e o dia fazem as mesmas consultas ao banco · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então com cem vezes mais pacientes e consultas, a lista, a agenda e o dia fazem as mesmas consultas ao banco.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-27`.
- **Status: 🧪**

## UC-CLIGES-28 · Cadastrar ao marcar não repete quem já existe, e nome diferente no mesmo celular é outra pessoa · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então cadastrar ao marcar não repete quem já existe, e nome diferente no mesmo celular é outra pessoa.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-28`.
- **Status: 🧪**

## UC-CLIGES-29 · Repasse segue o que ficou recebido · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então repasse segue o que ficou recebido: estorno desconta, receber de novo não dobra, baixa direta no Financeiro conta.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-29`.
- **Status: 🧪**

## UC-CLIGES-30 · Aviso em cima da hora conta como falta sem aviso; com a antecedência da clínica, não · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então aviso em cima da hora conta como falta sem aviso; com a antecedência da clínica, não.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-30`.
- **Status: 🧪**

## UC-CLIGES-31 · Só com a série ligada o feriado nacional também é pulado · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então só com a série ligada o feriado nacional também é pulado.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-31`.
- **Status: 🧪**

## UC-CLIGES-32 · A IA não recebe sobrenome curto, telefone com espaço, RG, responsável nem acompanhante · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então a IA não recebe sobrenome curto, telefone com espaço, RG, responsável nem acompanhante. Endereço, nascimento, conta bancária e o nome de qualquer outra pessoa também saem, mesmo sem estar no cadastro. Num texto todo em maiúsculas sai cada nome, e não só o primeiro; a letra no meio ("Neuza M. Prates"), o nome comum em minúsculas, a rua em minúsculas com número, o CPF com barra e o e-mail com espaço também saem. "Dor Crônica" e "Lúpus Eritematoso" ficam.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-32`.
- **Status: 🧪**

## UC-CLIGES-33 · O termo aceito e a entrada no vídeo aparecem no prontuário · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então o termo aceito e a entrada no vídeo aparecem no prontuário. Gerar o link de novo troca a sala e derruba o link velho, sem apagar o termo aceito nem a entrada.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-33`.
- **Status: 🧪**

## UC-CLIGES-34 · Importar traz também o histórico, cifrado, só leitura e sem repetir · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então importar traz também o histórico, cifrado, só leitura e sem repetir.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-34`.
- **Status: 🧪**

## UC-CLIGES-35 · Marcar sem profissional não repete a mesma consulta, e a busca acha por celular e CPF · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então marcar sem profissional não repete a mesma consulta, e a busca acha por celular e CPF.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-35`.
- **Status: 🧪**

# Clínica: lote recolhido, controlados e vacinas · `/clinica/gestao/{lotes,controlados,vacinas}` · US-CLIN-011 a 013

## UC-CLIGES-37 · Lote recolhido, controlados e vacinas nascem desligados · `must`
- **Aceite:** Dado a clínica sem as funções ligadas · Quando alguém abre as telas ou tenta gravar · Então a resposta é 404, as abas não aparecem e o material comum continua igual. A clínica que já existia recebe as permissões novas uma vez só.
- **Teste:** `EstoqueClinicoContratoTest`: `UC-CLIGES-37`.
- **Status: 🧪**

## UC-CLIGES-38 · Lote recolhido bloqueia o saldo e mostra quem avisar · `must`
- **Aceite:** Dado 60 unidades, 15 consultas com 3 cada e 5 descartadas · Quando o lote é bloqueado · Então restam 10 bloqueadas e 15 pacientes a avisar. O lote é achado mesmo digitado sem traço ou espaço; consulta nova não usa; bloquear ou avisar de novo não repete; consulta reaberta tira o paciente da lista; desligar a função não solta o lote.
- **Teste:** `EstoqueClinicoContratoTest`: `UC-CLIGES-38`.
- **Status: 🧪**

## UC-CLIGES-39 · Só quem pode vê os pacientes de um lote, e a abertura fica registrada · `must`
- **Aceite:** Dado um lote usado em pacientes · Quando a recepção ou outra clínica abre a lista ou o arquivo · Então a rota recusa. A recepção só entra se a clínica liberar no ajuste. Cada abertura e cada arquivo baixado ficam no registro de acesso do paciente.
- **Teste:** `EstoqueClinicoContratoTest`: `UC-CLIGES-39`.
- **Status: 🧪**

## UC-CLIGES-40 · Livro de controlado fecha a conta e não se apaga · `must`
- **Aceite:** Dado 20 ampolas, 12 aplicadas e 1 quebrada · Quando se abre o livro · Então o saldo é 7 pelos movimentos, pelos lançamentos e pelas colunas. Perda sem motivo, uso acima do saldo e lote vencido são recusados. Dose e motivo ficam cifrados e o banco não deixa mudar nem apagar.
- **Teste:** `EstoqueClinicoContratoTest`: `UC-CLIGES-40`.
- **Status: 🧪**

## UC-CLIGES-41 · Contagem diferente abre ocorrência · `must`
- **Aceite:** Dado o livro com 7 · Quando a contagem dá 6 · Então a ocorrência fica aberta e o saldo não muda sozinho. Ela fecha com explicação, uma vez só. Se houve lançamento depois da contagem, acertar o saldo pede contagem nova.
- **Teste:** `EstoqueClinicoContratoTest`: `UC-CLIGES-41`.
- **Status: 🧪**

## UC-CLIGES-42 · Controlado: repetir não grava de novo e estorno volta uma vez só · `must`
- **Aceite:** Dado um uso gravado · Quando o mesmo envio chega de novo ou o estorno é repetido · Então o saldo muda uma vez só. Entrada que já foi usada e estorno não se estornam.
- **Teste:** `EstoqueClinicoContratoTest`: `UC-CLIGES-42`.
- **Status: 🧪**

## UC-CLIGES-43 · A segunda pessoa é escolha da clínica · `must`
- **Aceite:** Dado a regra desligada, só na perda ou em tudo · Quando alguém lança · Então a segunda pessoa é pedida conforme a regra. Ela precisa ser outra, da equipe e com acesso aos controlados, e confirma com o próprio login.
- **Teste:** `EstoqueClinicoContratoTest`: `UC-CLIGES-43`.
- **Status: 🧪**

## UC-CLIGES-44 · Controlado e vacina recusam quem não pode, e não saem pela tela de material comum · `must`
- **Aceite:** Dado quem não tem permissão ou é de outra clínica · Quando abre a tela, o arquivo ou grava · Então a rota recusa e o saldo não muda. Controlado e vacina não entram, não são descartados e não viram receita pela tela de material comum.
- **Teste:** `EstoqueClinicoContratoTest`: `UC-CLIGES-44`.
- **Status: 🧪**

## UC-CLIGES-45 · Vacina sai do lote para o paciente, e temperatura fora da faixa isola o resto · `must`
- **Aceite:** Dado 30 doses, 22 aplicadas e 2 descartadas · Quando a máxima passa da faixa · Então 6 doses ficam isoladas e não são aplicadas até o responsável liberar. A mesma vacina no mesmo dia para a mesma pessoa é recusada. Estornar devolve a dose uma vez.
- **Teste:** `EstoqueClinicoContratoTest`: `UC-CLIGES-45`.
- **Status: 🧪**

## UC-CLIGES-46 · Dia sem leitura de temperatura aparece como pendência · `must`
- **Aceite:** Dado uma geladeira cadastrada · Quando passa um dia sem anotação · Então o dia aparece como pendência até alguém anotar. Leitura no futuro, antiga demais ou que não é número é recusada. Freezer aceita temperatura negativa.
- **Teste:** `EstoqueClinicoContratoTest`: `UC-CLIGES-46`.
- **Status: 🧪**

# Fisioterapia · `/fisio/gestao/*` · US-FISIO-120

## UC-CLIGES-36 · O mesmo pedido de série enviado de novo não marca outra leva · `must`
- **Aceite:** Dado uma série marcada para um paciente, num dia, hora e profissional · Quando o mesmo pedido chega de novo, junto ou depois · Então nada novo é marcado e a tela diz quantas sessões já existem. Série cancelada pode ser marcada de novo; outro horário é outra série. Vale também quando a primeira sessão foi cancelada ou remarcada: o aviso diz quantas continuam marcadas e quando é a última.
- **Teste:** `GestaoDaClinicaContratoTest`: `UC-CLIGES-36`.
- **Status: 🧪**

## UC-FGES-01 · Atendimento realizado gasta uma sessão, uma vez só; desligado, não gasta · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então atendimento realizado gasta uma sessão, uma vez só; desligado, não gasta.
- **Teste:** `GestaoDaFisioterapiaTest`: `UC-FGES-01`.
- **Status: 🧪**

## UC-FGES-02 · Falta e cancelamento seguem a regra da clínica; cancelar com aviso nunca gasta · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então falta e cancelamento seguem a regra da clínica; cancelar com aviso nunca gasta.
- **Teste:** `GestaoDaFisioterapiaTest`: `UC-FGES-02`.
- **Status: 🧪**

## UC-FGES-03 · Pacote vencido ou zerado não fica negativo · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então pacote vencido ou zerado não fica negativo: gasta o próximo, ou nenhum.
- **Teste:** `GestaoDaFisioterapiaTest`: `UC-FGES-03`.
- **Status: 🧪**

## UC-FGES-04 · Aviso de pacote vencendo, vencido com sobra e acabando · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então aviso de pacote vencendo, vencido com sobra e acabando.
- **Teste:** `GestaoDaFisioterapiaTest`: `UC-FGES-04`.
- **Status: 🧪**

## UC-FGES-05 · A clínica encerra o pacote · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então a clínica encerra o pacote: a sobra sai por lançamento inverso e a usada fica.
- **Teste:** `GestaoDaFisioterapiaTest`: `UC-FGES-05`.
- **Status: 🧪**

## UC-FGES-06 · Passar as consultas de quem faltou · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então passar as consultas de quem faltou: passa o que cabe e devolve o que não coube.
- **Teste:** `GestaoDaFisioterapiaTest`: `UC-FGES-06`.
- **Status: 🧪**

## UC-FGES-07 · Com a cifra ligada o registro novo fica ilegível no banco e o antigo continua legível · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então com a cifra ligada o registro novo fica ilegível no banco e o antigo continua legível.
- **Teste:** `GestaoDaFisioterapiaTest`: `UC-FGES-07`.
- **Status: 🧪**

## UC-FGES-09 · Com a cifra ligada, pré-anamnese, laudo biopsicossocial e documento emitido também ficam ilegíveis no banco · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então com a cifra ligada, pré-anamnese, laudo biopsicossocial e documento emitido também ficam ilegíveis no banco. Os objetivos da ficha também. O medicamento, a comorbidade escrita, as notas do exercício, a instrução de parada, o recado do check-in e o da consulta, a leitura do documento e o histórico do medicamento alterado também.
- **Teste:** `GestaoDaFisioterapiaTest`: `UC-FGES-09`.
- **Status: 🧪**

## UC-FGES-10 · Baixar o prontuário, abrir o preparo e gravar na ficha entram no relatório de acessos, uma linha cada · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então baixar o prontuário, abrir o preparo e gravar na ficha entram no relatório de acessos, uma linha cada. O que a mesma tela carrega depois conta na mesma abertura. Outra tela e arquivo baixado têm sempre a própria linha.
- **Teste:** `GestaoDaFisioterapiaTest`: `UC-FGES-10`.
- **Status: 🧪**

## UC-FGES-08 · Abrir a ficha fica registrado; quem só lê não liga função; a 99 não alcança · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então abrir a ficha fica registrado; quem só lê não liga função; a 99 não alcança.
- **Teste:** `GestaoDaFisioterapiaTest`: `UC-FGES-08`.
- **Status: 🧪**

## UC-FGES-11 · A sessão se conclui pela agenda quando a evolução do dia está assinada, e cada evolução fecha uma sessão só · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então a sessão se conclui pela agenda quando a evolução do dia está assinada, e cada evolução fecha uma sessão só.
- **Teste:** `GestaoDaFisioterapiaTest`: `UC-FGES-11`.
- **Status: 🧪**

# Associações · `/associacoes/gestao/*` · US-ASSOC-060

## UC-ASSOCV-01 · Tudo nasce desligado e função desligada responde 404 · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então tudo nasce desligado e função desligada responde 404.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-01`.
- **Status: 🧪**

## UC-ASSOCV-02 · Quem só lê não grava, não baixa planilha e não vê histórico; a vizinha não alcança nada · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então quem só lê não grava, não baixa planilha e não vê histórico; a vizinha não alcança nada.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-02`.
- **Status: 🧪**

## UC-ASSOCV-03 · Cadastro pelo link espera a diretoria quando a aprovação está ligada · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então cadastro pelo link espera a diretoria quando a aprovação está ligada.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-03`.
- **Status: 🧪**

## UC-ASSOCV-04 · Desligar para a cobrança dos meses seguintes · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então desligar para a cobrança dos meses seguintes.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-04`.
- **Status: 🧪**

## UC-ASSOCV-05 · Quem saiu volta no mesmo cadastro, sem pagar os meses fora · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então quem saiu volta no mesmo cadastro, sem pagar os meses fora.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-05`.
- **Status: 🧪**

## UC-ASSOCV-06 · Suspensa volta a cobrar quando a diretoria retoma · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então suspensa volta a cobrar quando a diretoria retoma.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-06`.
- **Status: 🧪**

## UC-ASSOCV-07 · Marcar como pago quita só o que é devido, e o segundo clique não baixa o mês que vem · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então marcar como pago quita só o que é devido, e o segundo clique não baixa o mês que vem.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-07`.
- **Status: 🧪**

## UC-ASSOCV-08 · Categoria isenta não recebe cobrança e desconto conta certo no centavo · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então categoria isenta não recebe cobrança e desconto conta certo no centavo.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-08`.
- **Status: 🧪**

## UC-ASSOCV-09 · Mudar o valor vale para o próximo mês e não mexe no que já foi lançado · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então mudar o valor vale para o próximo mês, tanto para quem já era associado quanto para quem entrou depois, e não mexe no que já foi lançado.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-09`.
- **Status: 🧪**

## UC-ASSOCV-10 · Desconto que acabou volta ao valor cheio sozinho, só em quem ligou a função · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então desconto que acabou volta ao valor cheio sozinho, só em quem ligou a função.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-10`.
- **Status: 🧪**

## UC-ASSOCV-11 · Quem já saiu com cobrança ativa aparece no comando, e só encerra com --gravar · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então quem já saiu com cobrança ativa aparece no comando, e só encerra com --gravar.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-11`.
- **Status: 🧪**

## UC-ASSOCV-12 · Acordo de atrasados · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então acordo de atrasados: as parcelas somam a dívida, e desfazer devolve só o que falta.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-12`.
- **Status: 🧪**

## UC-ASSOCV-13 · Carteirinha deixa de valer com atraso acima da regra e volta quando paga · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então carteirinha deixa de valer com atraso acima da regra e volta quando paga.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-13`.
- **Status: 🧪**

## UC-ASSOCV-14 · Exclusão segue motivo, defesa, decisão e recurso; só o fim desliga · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então exclusão segue motivo, defesa, decisão e recurso; só o fim desliga.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-14`.
- **Status: 🧪**

## UC-ASSOCV-15 · Dependente fica no titular e sai sem apagar · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então dependente fica no titular e sai sem apagar.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-15`.
- **Status: 🧪**

## UC-ASSOCV-16 · Separar por cidade e interesse, com página e planilha que não vira fórmula · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então separar por cidade e interesse, com página e planilha que não vira fórmula.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-16`.
- **Status: 🧪**

## UC-ASSOCV-17 · Transferir encerra a cobrança de uma e segue na outra da mesma rede · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então transferir encerra a cobrança de uma e segue na outra da mesma rede.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-17`.
- **Status: 🧪**

## UC-ASSOCV-18 · Convocação respeita o prazo do estatuto e a lista traz só quem pode votar · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então convocação respeita o prazo do estatuto e a lista traz só quem pode votar.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-18`.
- **Status: 🧪**

## UC-ASSOCV-19 · Primeira convocação pede o quórum, a segunda abre com menos · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então primeira convocação pede o quórum, a segunda abre com menos.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-19`.
- **Status: 🧪**

## UC-ASSOCV-20 · Quórum da assembleia realizada não muda quando alguém sai depois · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então quórum da assembleia realizada não muda quando alguém sai depois.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-20`.
- **Status: 🧪**

## UC-ASSOCV-21 · Deliberação não aceita mais votos que pessoas presentes · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então deliberação não aceita mais votos que pessoas presentes.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-21`.
- **Status: 🧪**

## UC-ASSOCV-22 · Eleição pelo link · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então eleição pelo link: um voto por pessoa, secreto, e a apuração bate com o recibo.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-22`.
- **Status: 🧪**

## UC-ASSOCV-23 · Voto fora do prazo e cédula adulterada não passam · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então voto fora do prazo e cédula adulterada não passam.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-23`.
- **Status: 🧪**

## UC-ASSOCV-24 · Evento com vaga limitada · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então evento com vaga limitada: o próximo da espera entra quando alguém cancela.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-24`.
- **Status: 🧪**

## UC-ASSOCV-25 · Evento só de associados não revela quem é da associação · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então evento só de associados não revela quem é da associação.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-25`.
- **Status: 🧪**

## UC-ASSOCV-26 · Contas do período batem com as baixas, estorno sai e o texto não traz nome · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então contas do período batem com as baixas, estorno sai e o texto não traz nome.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-26`.
- **Status: 🧪**

## UC-ASSOCV-27 · Previsão, inadimplência e mensagem pronta para quem está em atraso · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então previsão, inadimplência e mensagem pronta para quem está em atraso.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-27`.
- **Status: 🧪**

## UC-ASSOCV-28 · Parecer do conselho · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então parecer do conselho: cada um com a própria conta, e não fecha se as contas mudaram.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-28`.
- **Status: 🧪**

## UC-ASSOCV-29 · Doação mensal com falha avisada, recibo numerado e recibo do ano · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então doação mensal com falha avisada, recibo numerado e recibo do ano.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-29`.
- **Status: 🧪**

## UC-ASSOCV-30 · Voluntário aceita o termo antes das horas e o certificado se confere · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então voluntário aceita o termo antes das horas e o certificado se confere.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-30`.
- **Status: 🧪**

## UC-ASSOCV-31 · Contribuição das filiadas · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então contribuição das filiadas: uma por mês, e quem não tem representante é avisado.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-31`.
- **Status: 🧪**

## UC-ASSOCV-32 · Mandato avisa antes, troca de diretoria mostra ou corta o acesso, e a transparência só abre publicada · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então mandato avisa antes, troca de diretoria mostra ou corta o acesso, e a transparência só abre publicada.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-32`.
- **Status: 🧪**

## UC-ASSOCV-33 · Perfil abre só a parte dele, e quem não tem perfil continua como antes · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então perfil abre só a parte dele, e quem não tem perfil continua como antes. O mesmo vale para as telas abertas a partir da ficha.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-33`.
- **Status: 🧪**

## UC-ASSOCV-34 · Histórico guarda quem mudou, com antes e depois, e não aceita edição · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então histórico guarda quem mudou, com antes e depois, e não aceita edição.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-34`.
- **Status: 🧪**

## UC-ASSOCV-35 · Com muita gente a geração vai em lotes para a fila, e repetir o lote não duplica · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então com muita gente a geração vai em lotes para a fila, e repetir o lote não duplica.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-35`.
- **Status: 🧪**

## UC-ASSOCV-36 · Mensalidade suspensa aparece na gestão, retoma pela lista · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então mensalidade suspensa aparece na gestão, retoma pela lista, e a tela diz quando há mais associados do que mostra.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-36`.
- **Status: 🧪**

## UC-ASSOCV-37 · Pix ou boleto pago dá baixa sozinho na mensalidade certa, uma vez, mesmo com o aviso do banco repetido · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então Pix ou boleto pago dá baixa sozinho na mensalidade certa, uma vez, mesmo com o aviso do banco repetido.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-37`.
- **Status: 🧪**

## UC-ASSOCV-38 · Sem ligar as funções, desligar e marcar como pago continuam como sempre foram, e a tela avisa da cobrança · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então sem ligar as funções, desligar e marcar como pago continuam como sempre foram, e a tela avisa da cobrança.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-38`.
- **Status: 🧪**

## UC-ASSOCV-39 · Acordo não entra por cima de mensalidade que acabou de ser paga · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então acordo não entra por cima de mensalidade que acabou de ser paga.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-39`.
- **Status: 🧪**

## UC-ASSOCV-40 · Quem saiu da diretoria é achado pelo cargo, e nome parecido vira aviso, nunca corte · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então quem saiu da diretoria é achado pelo cargo, e nome parecido vira aviso, nunca corte.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-40`.
- **Status: 🧪**

## UC-ASSOCV-41 · Em cada perfil, todo botão que aparece funciona, e acordo de dinheiro é só da tesouraria · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então em cada perfil, todo botão que aparece funciona, e acordo de dinheiro é só da tesouraria.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-41`.
- **Status: 🧪**

## UC-ASSOCV-42 · Transparência traz cada item da lei, diz o que falta e sai do ar com a função · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então transparência traz cada item da lei, diz o que falta e sai do ar com a função.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-42`.
- **Status: 🧪**

## UC-ASSOCV-43 · Dinheiro de projeto fica fora do saldo da associação, com o que entrou e o que gastou · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então dinheiro de projeto fica fora do saldo da associação, com o que entrou e o que gastou.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-43`.
- **Status: 🧪**

## UC-ASSOCV-44 · Evento fora do ar com a função desligada, e pedido torto não derruba a página · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então evento fora do ar com a função desligada, e pedido torto não derruba a página.
- **Teste:** `GestaoDaAssociacaoVidaContratoTest`: `UC-ASSOCV-44`.
- **Status: 🧪**

## UC-ASSOCV-45 · 120 pacotes, 10 vencidos e 40 cestas de 2 deixam 30, no saldo e nos lotes · `must`
- **Aceite:** Dado a empresa com a função ligada e 120 pacotes doados, 10 deles com validade mais curta · Quando os 10 vencem e saem do estoque, e 40 famílias recebem uma cesta de 2 · Então restam 30 no saldo da filial e na soma dos lotes, e a prestação de contas do doador diz 120, 80, 10 e 30, sem nome de família.
- **Teste:** `AlimentosDoadosContratoTest`: `UC-ASSOCV-45`.
- **Status: 🧪**

## UC-ASSOCV-46 · Sai primeiro o que vence antes, e vencido não entra em cesta · `must`
- **Aceite:** Dado lotes com validades diferentes, um sem data e um vencido · Quando a cesta é entregue · Então sai do lote que vence antes, o sem data fica por último, o vencido não sai, e a cesta que só fecharia com vencido é recusada.
- **Teste:** `AlimentosDoadosContratoTest`: `UC-ASSOCV-46`.
- **Status: 🧪**

## UC-ASSOCV-47 · A segunda cesta no mês pede autorização e motivo · `must`
- **Aceite:** Dado uma família que já recebeu no mês · Quando alguém entrega outra · Então sem a permissão é recusada; com ela, só com o motivo escrito; no mês seguinte sai normalmente.
- **Teste:** `AlimentosDoadosContratoTest`: `UC-ASSOCV-47`.
- **Status: 🧪**

## UC-ASSOCV-48 · Clique repetido grava uma vez, e cancelar devolve aos mesmos lotes uma vez só · `must`
- **Aceite:** Dado uma doação e uma entrega gravadas · Quando a pessoa clica de novo ou cancela duas vezes · Então há um só registro, o saldo e cada lote voltam ao que eram uma vez, e doação que já saiu em parte não se cancela.
- **Teste:** `AlimentosDoadosContratoTest`: `UC-ASSOCV-48`.
- **Status: 🧪**

## UC-ASSOCV-49 · Alimentos: desligada não existe, e a vizinha e quem não tem permissão são recusados na rota · `must`
- **Aceite:** Dado as doze gravações e a tela · Quando a função está desligada, falta a permissão ou a pessoa é de outra empresa · Então a rota responde 404, 403 ou recusa, e nada muda; quem só recebe alimento não vê família nenhuma.
- **Teste:** `AlimentosDoadosContratoTest`: `UC-ASSOCV-49`.
- **Status: 🧪**

## UC-ASSOCV-50 · Nome da família só na tela de quem atende, e o Início avisa o que vence · `must`
- **Aceite:** Dado uma família atendida e alimento perto de vencer · Quando se olha o banco, o ajuste de estoque, a trilha e o Início · Então o nome não aparece em nenhum deles, e o Início traz só a quantidade.
- **Teste:** `AlimentosDoadosContratoTest`: `UC-ASSOCV-50`.
- **Status: 🧪**

## UC-ASSOCV-51 · 10 cadeiras, 7 emprestadas e 1 no conserto deixam 2 livres; voltam 2 e ficam 5 e 4 · `must`
- **Aceite:** Dado 10 cadeiras no Patrimônio · Quando 7 saem, 1 vai para conserto e depois voltam 2 · Então os livres são 2 e depois 4, com 5 emprestadas, também na conta direta das linhas; pedir ou baixar mais do que há livre é recusado.
- **Teste:** `EmprestimoAoAssociadoContratoTest`: `UC-ASSOCV-51`.
- **Status: 🧪**

## UC-ASSOCV-52 · Véspera e atraso aparecem com nome e telefone · `must`
- **Aceite:** Dado um empréstimo que vence amanhã · Quando chega a véspera e depois passa o prazo · Então a tela diz "Vence amanhã" e "Atrasado há 3 dias" com nome e telefone, o Início mostra só a quantidade, e nada é enviado.
- **Teste:** `EmprestimoAoAssociadoContratoTest`: `UC-ASSOCV-52`.
- **Status: 🧪**

## UC-ASSOCV-53 · Devolução em partes separa o conserto, e só associado ativo leva · `must`
- **Aceite:** Dado 3 bens emprestados a um associado · Quando voltam em partes, com um para conserto, ou o clique se repete · Então cada devolução conta uma vez, nunca passa do que falta, e quem não é associado ativo é recusado.
- **Teste:** `EmprestimoAoAssociadoContratoTest`: `UC-ASSOCV-53`.
- **Status: 🧪**

## UC-ASSOCV-54 · Empréstimos: desligada não existe, e a manutenção antiga não muda o saldo · `must`
- **Aceite:** Dado um empréstimo e uma manutenção do Patrimônio sem quantidade · Quando a função está desligada, falta a permissão ou a pessoa é de outra empresa · Então a rota recusa, nada muda, e a manutenção sem quantidade segue sem mexer nos livres.
- **Teste:** `EmprestimoAoAssociadoContratoTest`: `UC-ASSOCV-54`.
- **Status: 🧪**

# Captação · `/captacao/gestao/*` · US-CAPT-020

## UC-CAPTX-01 · Tudo nasce desligado, quem só lê não grava e a vizinha não alcança o projeto · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então tudo nasce desligado, quem só lê não grava e a vizinha não alcança o projeto.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-01`.
- **Status: 🧪**

## UC-CAPTX-02 · Remanejar · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então remanejar: outra pessoa aprova, o total não muda e não sai mais que o saldo.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-02`.
- **Status: 🧪**

## UC-CAPTX-03 · Rateio · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então rateio: as partes somam a nota, centavo por centavo, em cada projeto.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-03`.
- **Status: 🧪**

## UC-CAPTX-04 · Despesa acima do item avisa ao lançar e nota repetida é recusada · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então despesa acima do item avisa ao lançar e nota repetida é recusada.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-04`.
- **Status: 🧪**

## UC-CAPTX-05 · Conta própria · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então conta própria: não é a da mensalidade nem a de outro projeto, e avisa aporte em outra conta.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-05`.
- **Status: 🧪**

## UC-CAPTX-06 · Aporte vira um título só, e retirado sai do Financeiro · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então aporte vira um título só, e retirado sai do Financeiro.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-06`.
- **Status: 🧪**

## UC-CAPTX-07 · Frequência por oficina e por meta conta pessoa uma vez, sem repetir o dia · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então frequência por oficina e por meta conta pessoa uma vez, sem repetir o dia.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-07`.
- **Status: 🧪**

## UC-CAPTX-08 · Resultado por projeto mostra o que devolver, e impacto separa por financiador e período · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então resultado por projeto mostra o que devolver, e impacto separa por financiador e período.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-08`.
- **Status: 🧪**

## UC-CAPTX-09 · Edital aberto aparece com os dias que faltam; o que já fechou some · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então edital aberto aparece com os dias que faltam; o que já fechou some.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-09`.
- **Status: 🧪**

## UC-CAPTX-10 · Com 400 despesas de centavos quebrados a prestação fecha igual à soma das linhas · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então com 400 despesas de centavos quebrados a prestação fecha igual à soma das linhas.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-10`.
- **Status: 🧪**

## UC-CAPTX-11 · A IA só devolve rascunho para copiar, sem documento no pedido e dentro do limite da empresa · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então a IA só devolve rascunho para copiar, sem documento no pedido e dentro do limite da empresa. Nome, documento, telefone, endereço e conta não vão no pedido, e só provedor que não treina com o conteúdo recebe. **E:** se a IA não responder, a pessoa lê "A IA não respondeu agora" e pode tentar de novo; nada muda e o uso não conta.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-11`.
- **Status: 🧪**

## UC-CAPTX-12 · Com a prestação entregue, despesa nova só depois de reabrir · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então com a prestação entregue, despesa nova só depois de reabrir.
- **Teste:** `CaptacaoExecucaoContratoTest`: `UC-CAPTX-12`.
- **Status: 🧪**

# Escritório de advocacia · `/juridico/escritorio/gestao/* e /juridico/escritorio/prazos` · US-JURIDICO-030

## UC-JURG-01 · Tudo nasce desligado e função desligada responde 404 · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então tudo nasce desligado e função desligada responde 404.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-01`.
- **Status: 🧪**

## UC-JURG-02 · Com tudo ligado as telas abrem, e quem não é gestor não entra em dinheiro, equipe nem funções · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então com tudo ligado as telas abrem, e quem não é gestor não entra em dinheiro, equipe nem funções.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-02`.
- **Status: 🧪**

## UC-JURG-03 · Número do CNJ · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então número do CNJ: dígito errado não entra, tribunal sai do número e o mesmo processo não entra duas vezes.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-03`.
- **Status: 🧪**

## UC-JURG-04 · Conflito de interesse · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então conflito de interesse: avisa pelo nome ou pelo documento, só abre depois de conferir, e não mostra o caso.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-04`.
- **Status: 🧪**

## UC-JURG-05 · Cliente do vizinho não entra e o caso do vizinho responde 404 em toda rota · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então cliente do vizinho não entra e o caso do vizinho responde 404 em toda rota.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-05`.
- **Status: 🧪**

## UC-JURG-06 · Andamento à mão fica em ordem, não repete, e a explicação vira mensagem para o advogado enviar · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então andamento à mão fica em ordem, não repete, e a explicação vira mensagem para o advogado enviar.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-06`.
- **Status: 🧪**

## UC-JURG-07 · Feriado do estado e do tribunal entra na conta do prazo · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então feriado do estado e do tribunal entra na conta do prazo.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-07`.
- **Status: 🧪**

## UC-JURG-08 · Prazo vencido fica no topo; cumprido guarda quem · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então prazo vencido fica no topo; cumprido guarda quem, quando e o comprovante; comprovante só abre para quem vê o caso.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-08`.
- **Status: 🧪**

## UC-JURG-09 · Prazo lançado errado é cancelado com motivo · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então prazo lançado errado é cancelado com motivo: sai das listas e dos avisos e continua no caso.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-09`.
- **Status: 🧪**

## UC-JURG-10 · Com a dupla conferência, quem lançou não confere e o prazo só se cumpre depois · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então com a dupla conferência, quem lançou não confere e o prazo só se cumpre depois.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-10`.
- **Status: 🧪**

## UC-JURG-11 · Aviso ao advogado todo dia até cumprir, sem repetir no dia · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então aviso ao advogado todo dia até cumprir, sem repetir no dia, para o substituto na ausência e sem nome do cliente.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-11`.
- **Status: 🧪**

## UC-JURG-12 · Audiência com local e link, sem choque de horário, no calendário sem nome do cliente e com lembrete pronto · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então audiência com local e link, sem choque de horário, no calendário sem nome do cliente e com lembrete pronto.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-12`.
- **Status: 🧪**

## UC-JURG-13 · Caso sigiloso some da lista, da busca, do quadro, do prazo e da auditoria para quem não está nele · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então caso sigiloso some da lista, da busca, do quadro, do prazo e da auditoria para quem não está nele, até para o gestor.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-13`.
- **Status: 🧪**

## UC-JURG-14 · Barreira interna · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então barreira interna: quem está nela não abre nem encontra os casos do cliente, mesmo gestor, e não tira a própria.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-14`.
- **Status: 🧪**

## UC-JURG-15 · Unidades · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então unidades: cada pessoa vê os casos da sua, o gestor vê todas.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-15`.
- **Status: 🧪**

## UC-JURG-16 · Estagiário prepara, mas não cumpre prazo, não aprova nem protocola peça e não encerra caso · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então estagiário prepara, mas não cumpre prazo, não aprova nem protocola peça e não encerra caso.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-16`.
- **Status: 🧪**

## UC-JURG-17 · Advogado que sai · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então advogado que sai: casos, prazos e compromissos abertos passam e o acesso é cortado.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-17`.
- **Status: 🧪**

## UC-JURG-18 · Diário · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então Diário: publicada no dia útil seguinte, prazo do dia útil depois, nada repete e o que não tem caso fica na lista.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-18`.
- **Status: 🧪**

## UC-JURG-19 · Diário fora do ar não avança a marca · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então Diário fora do ar não avança a marca: a próxima busca traz o que faltou, e publicação sem número não se perde.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-19`.
- **Status: 🧪**

## UC-JURG-20 · Mil publicações tratadas em lote · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então mil publicações tratadas em lote: as que têm caso ganham prazo e as outras continuam na lista.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-20`.
- **Status: 🧪**

## UC-JURG-21 · Andamento do tribunal entra sozinho, sem repetir, e sem a chave configurada não consulta · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então andamento do tribunal entra sozinho, sem repetir, e sem a chave configurada não consulta.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-21`.
- **Status: 🧪**

## UC-JURG-22 · Quadro por etapa, com a etapa nova criando o próximo passo uma vez e o tempo parado no painel · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então quadro por etapa, com a etapa nova criando o próximo passo uma vez e o tempo parado no painel. A tarefa conta os dias de expediente do escritório: não espera o recesso do tribunal e pula o feriado cadastrado.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-22`.
- **Status: 🧪**

## UC-JURG-23 · Honorário fixo · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então honorário fixo: as parcelas somam o contrato e entram no Financeiro uma vez.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-23`.
- **Status: 🧪**

## UC-JURG-24 · Honorário mensal · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então honorário mensal: um por mês, sem repetir, para no fim do contrato e no caso encerrado.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-24`.
- **Status: 🧪**

## UC-JURG-25 · Êxito sobre o que o cliente recebeu, com o limite do contrato e sem passar da vantagem dele (OAB, art. 50) · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então êxito sobre o que o cliente recebeu, com o limite do contrato e sem passar da vantagem dele (OAB, art. 50).
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-25`.
- **Status: 🧪**

## UC-JURG-26 · Horas viram cobrança uma vez, sem passar de 24 no dia, e a hora que não cobra fica de fora · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então horas viram cobrança uma vez, sem passar de 24 no dia, e a hora que não cobra fica de fora.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-26`.
- **Status: 🧪**

## UC-JURG-27 · Despesa a reembolsar junta em uma conta; a do escritório pesa no resultado do caso · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então despesa a reembolsar junta em uma conta; a do escritório pesa no resultado do caso.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-27`.
- **Status: 🧪**

## UC-JURG-28 · Dinheiro do cliente fica separado, não passa do saldo, não se apaga, e o caso só encerra zerado · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então dinheiro do cliente fica separado, não passa do saldo, não se apaga, e o caso só encerra zerado.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-28`.
- **Status: 🧪**

## UC-JURG-29 · Honorário recebido se divide na equipe sem perder centavo e não passa de 100% · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então honorário recebido se divide na equipe sem perder centavo e não passa de 100%.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-29`.
- **Status: 🧪**

## UC-JURG-30 · Peça guarda todas as versões, quem escreveu não aprova, e protocolada não muda mais · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então peça guarda todas as versões, quem escreveu não aprova, e protocolada não muda mais.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-30`.
- **Status: 🧪**

## UC-JURG-31 · Rascunho por IA · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então rascunho por IA: com fonte, sem o nome da pessoa no pedido, avisa citação de fora e só vale depois de aceito. Nome em maiúsculas ou sem acento, parente, documento, telefone, endereço e conta não vão no pedido. Cada parte tem a sua marca e volta com o nome certo; o que não volta fica como "[completar: …]" e impede a aprovação. **E:** se a IA não responder, a pessoa lê "A IA não respondeu agora" e pode tentar de novo; nada muda e o uso não conta.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-31`.
- **Status: 🧪**

## UC-JURG-32 · Cliente acompanha pelo link em palavras simples · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então cliente acompanha pelo link em palavras simples: nunca o andamento cru; link novo derruba o velho.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-32`.
- **Status: 🧪**

## UC-JURG-33 · Pré-cadastro pelo link · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então pré-cadastro pelo link: uma vez só, guardado cifrado, aceito vira cliente sem duplicar, recusado apaga tudo.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-33`.
- **Status: 🧪**

## UC-JURG-34 · Correspondente entrega pelo link sem ver o caso, e as contas aceitas entram uma vez no custo · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então correspondente entrega pelo link sem ver o caso, e as contas aceitas entram uma vez no custo.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-34`.
- **Status: 🧪**

## UC-JURG-35 · Carteira por planilha · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então carteira por planilha: prévia não grava, mil processos entram sem repetir e o risco vira provisão.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-35`.
- **Status: 🧪**

## UC-JURG-36 · Relatório por cliente traz etapa e o que foi escrito para ele · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então relatório por cliente traz etapa e o que foi escrito para ele, sem anotação interna; o encerrado do período aparece.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-36`.
- **Status: 🧪**

## UC-JURG-37 · Lista e busca do escritório por página · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então lista e busca do escritório por página: cliente depois do 500º é achado ao abrir caso, pelo nome e pelo processo.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-37`.
- **Status: 🧪**

## UC-JURG-38 · A rotina do dia só trabalha para quem ligou, repete sem duplicar e o erro de um não para o resto · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então a rotina do dia só trabalha para quem ligou, repete sem duplicar e o erro de um não para o resto.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-38`.
- **Status: 🧪**

## UC-JURG-39 · Exportar o caso leva processo, partes, andamento, dinheiro e todas as versões da peça · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então exportar o caso leva processo, partes, andamento, dinheiro e todas as versões da peça.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-39`.
- **Status: 🧪**

## UC-JURG-40 · "Novo caso" da lista também confere o conflito, quando a função está ligada · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então "Novo caso" da lista também confere o conflito, quando a função está ligada.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-40`.
- **Status: 🧪**

## UC-JURG-41 · Quem saiu não recebe prazo nem aviso, mesmo sendo o substituto de alguém · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então quem saiu não recebe prazo nem aviso, mesmo sendo o substituto de alguém.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-41`.
- **Status: 🧪**

## UC-JURG-42 · Estagiário na equipe do caso não cumpre prazo nem encerra aquele caso, e nos outros continua como era · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então estagiário na equipe do caso não cumpre prazo nem encerra aquele caso, e nos outros continua como era.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-42`.
- **Status: 🧪**

## UC-JURG-43 · Caso não vai para quem está na barreira do cliente · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então caso não vai para quem está na barreira do cliente.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-43`.
- **Status: 🧪**

## UC-JURG-44 · Clique repetido em hora, despesa e dinheiro do cliente grava uma vez, e o errado se corrige sem apagar · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então clique repetido em hora, despesa e dinheiro do cliente grava uma vez, e o errado se corrige sem apagar.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-44`.
- **Status: 🧪**

## UC-JURG-45 · Honorário cancelado no Financeiro não gasta o limite do êxito, e hora ou despesa volta a poder ser cobrada · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então honorário cancelado no Financeiro não gasta o limite do êxito, e hora ou despesa volta a poder ser cobrada.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-45`.
- **Status: 🧪**

## UC-JURG-46 · Prazo criminal corre em dias corridos, com a pausa do fim do ano e as exceções, e prazo em dobro dobra · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então prazo criminal corre em dias corridos, com a pausa do fim do ano e as exceções, e prazo em dobro dobra.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-46`.
- **Status: 🧪**

## UC-JURG-47 · Com unidades, o caso novo nasce na unidade de quem abre, e pedido torto não derruba a tela · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então com unidades, o caso novo nasce na unidade de quem abre, e pedido torto não derruba a tela.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-47`.
- **Status: 🧪**

## UC-JURG-48 · O mesmo prazo enviado duas vezes seguidas entra uma vez · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então o mesmo prazo enviado duas vezes seguidas entra uma vez, e no Financeiro o honorário aparece com o nome do cliente.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-48`.
- **Status: 🧪**

## UC-JURG-49 · No caso do escritório, contrato e petição falam de cliente e da ação certa; o da associação não muda · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então no caso do escritório, contrato e petição falam de cliente e da ação certa; o da associação não muda.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-49`.
- **Status: 🧪**

## UC-JURG-50 · O conflito vê cliente sem caso e quem espera resposta, e o aviso não sai em verde · `must`
- **Aceite:** Dado um cliente aceito que ainda não tem caso, ou uma pessoa que pediu atendimento · Quando o escritório confere o nome ou o CPF · Então a tela diz quem é e em que situação está, num aviso de atenção que fica na tela, não numa confirmação verde; o mesmo ao incluir a parte contrária e ao aceitar um pré-cadastro. Sem nada encontrado, a mensagem é neutra. O da empresa vizinha nunca aparece. Um pré-cadastro que não abre é pulado e não derruba a conferência.
- **Regressão que defende:** "Nada encontrado" para quem já é cliente; aviso de possível conflito com sinal de certo.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-50` · `tests/js/gestao-painel.test.tsx` · `tests/js/flash-toast.test.ts`.
- **Status: 🧪**

## UC-JURG-51 · A peça continua de onde parou e o caso só mostra o que é dele · `must`
- **Aceite:** Dado um caso com documento gerado e peça gravada · Quando a pessoa pede nova versão · Então o texto anterior já vem escrito, e o de outra empresa não abre; procuração e contrato trazem o nome do cliente; o quadro do CNIS só aparece no caso previdenciário.
- **Teste:** `GestaoDoEscritorioContratoTest`: `UC-JURG-51` · `tests/js/gestao-painel.test.tsx`.
- **Status: 🧪**

# Cliques ao mesmo tempo · `todas` · US-CLIN-010

## UC-JUNTOS-01 · Clínica · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então clínica: quatro marcações no mesmo horário do mesmo profissional, uma só entra.
- **Teste:** `CliquesJuntosTest`: `UC-JUNTOS-01`.
- **Status: 🧪**

## UC-JUNTOS-02 · Fisioterapia · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então fisioterapia: quatro marcações no mesmo horário, uma só entra.
- **Teste:** `CliquesJuntosTest`: `UC-JUNTOS-02`.
- **Status: 🧪**

## UC-JUNTOS-03 · Associação · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então associação: quatro cliques em Gerar mensalidade cobram uma vez.
- **Teste:** `CliquesJuntosTest`: `UC-JUNTOS-03`.
- **Status: 🧪**

## UC-JUNTOS-05 · Associação · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então associação: acordo e pagamento na mesma hora, a mensalidade segue um caminho só.
- **Teste:** `CliquesJuntosTest`: `UC-JUNTOS-05`.
- **Status: 🧪**

## UC-JUNTOS-06 · Associação · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então associação: quatro cliques em Marcar como pago, com atraso e o mês seguinte já lançado, baixam só o atraso.
- **Teste:** `CliquesJuntosTest`: `UC-JUNTOS-06`.
- **Status: 🧪**

## UC-JUNTOS-04 · Escritório · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então escritório: quatro repasses do mesmo dinheiro do cliente, um só sai.
- **Teste:** `CliquesJuntosTest`: `UC-JUNTOS-04`.
- **Status: 🧪**

## UC-JURJOR-01 · Escritório: do primeiro contato ao honorário recebido · `must`
- **Aceite:** Dado um escritório fictício (98, vizinho 99) · Quando confere conflito, abre o caso com número CNJ, conta o prazo com recesso, prepara a peça, contrata o honorário em parcelas e recebe a primeira · Então o prazo cai no dia certo, a parcela de 1.666,67 entra uma vez no Financeiro com o nome do cliente e o caso mostra o recebido · E o vizinho recebe 404.
- **Teste:** `Modules/Juridico/Tests/Feature/JornadaEscritorioTest.php`
- **Status: 🧪**

# Tabela de alimentos da clínica · `/nutricao` · US-NUT-013

## UC-NUTC-01 · O plano é somado pela tabela da clínica e o que falta é dito, não escondido · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então o plano é somado pela tabela da clínica e o que falta é dito, não escondido.
- **Teste:** `NutricaoCalculoDoPlanoTest`: `UC-NUTC-01`.
- **Status: 🧪**

## UC-NUTC-02 · Repetir a tabela atualiza e não duplica; sem nome ou kcal, recusa · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então repetir a tabela atualiza e não duplica; sem nome ou kcal, recusa.
- **Teste:** `NutricaoCalculoDoPlanoTest`: `UC-NUTC-02`.
- **Status: 🧪**

## UC-NUTC-03 · A 99 não vê a tabela nem o cálculo da 98 · `must`
- **Aceite:** Dado a empresa com a função ligada · Quando a pessoa faz o que o caso descreve · Então a 99 não vê a tabela nem o cálculo da 98.
- **Teste:** `NutricaoCalculoDoPlanoTest`: `UC-NUTC-03`.
- **Status: 🧪**

---

## Backlog de casos (sem id: entram quando tiverem teste que os defenda)

- **[BACKLOG]** Conferir o lote TISS contra o validador oficial da ANS (depende do arquivo da operadora).
- **[BACKLOG]** Consulta real ao Diário Eletrônico e ao DataJud (depende da chave e do termo de uso do CNJ).

## Trilha do tempo
- 2026-12-25 · [CC] criado com US-CLIN-010, US-FISIO-120, US-ASSOC-060, US-CAPT-020, US-JURIDICO-030, US-NUT-013. Refs: UI-0013 · ADR 0264 G-1/G-2.
