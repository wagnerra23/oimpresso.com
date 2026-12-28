---
id: resources-js-pages-site-passo-de-acesso-casos
casos: Site/PassoDeAcesso · /acesso/confirmar
irmaos: PassoDeAcesso.charter.md (lei) · PassoDeAcesso.tsx (código)
tecnica: Caso de uso = o que quem entra precisa resolver + critério de aceite verificável (Dado/Quando/Então)
por_que: é a barreira que faz a senha roubada não bastar.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Confirmar o acesso

> Teste: [`SegurancaDaEmpresaTest.php`](../../../../tests/Feature/Users/SegurancaDaEmpresaTest.php), lane `acessos-pest.yml`.

## UC-SPASSO-01 · Digitar o código, que vale uma vez
- **Aceite:** Dado o segundo fator ligado · Quando entro numa sessão nova · Então qualquer tela leva a `/acesso/confirmar` · E o código usado antes é recusado · E o seguinte abre o sistema.
- **Status: 🧪**

## UC-SPASSO-02 · Código de reserva entra uma vez
- **Aceite:** Dado um código de reserva · Quando uso · Então entra · E o mesmo código não entra de novo.
- **Status: 🧪**

## UC-SPASSO-03 · Cinco erros travam por um tempo
- **Aceite:** Dado cinco códigos errados · Quando digito o certo · Então ainda é recusado até o tempo passar.
- **Status: 🧪**

## UC-SPASSO-04 · Criar a senha pelo link do convite
- **Aceite:** Dado o link que recebi · Quando abro · Então vejo o meu usuário e crio a senha · E depois entro pelo login · E link vencido, usado ou alterado leva ao login com o motivo.
- **Teste:** `PessoasEDadosTest` ("UC-USR-13").
- **Status: 🧪**

## UC-SPASSO-05 · Exigir o código vale também para o aplicativo já conectado · `[T0]`
- **Aceite:** Dado pessoas com o aplicativo conectado só com a senha · Quando o administrador passa a exigir o código · Então esses acessos são encerrados e a tela diz quantos · E quem já usava o código, a chave de integração e as outras empresas não mudam.
- **Status: 🧪**

## UC-SPASSO-06 · Arquivo enviado espera o código · `[T0]`
- **Aceite:** Dado que falta digitar o código, ou que a conta foi desligada · Quando a pessoa abre o endereço de um arquivo enviado · Então volta para confirmar o acesso, como nas telas · E a foto de vitrine continua aberta para todos.
- **Status: 🧪**
