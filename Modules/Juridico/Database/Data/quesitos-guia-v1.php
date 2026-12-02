<?php

/*
 * Catálogo de quesitos-guia da perícia, versão 1 (US-JURIDICO-017 · ADR 0468 D4).
 *
 * O QUE É: perguntas-guia, em redação própria, do que a perícia precisa responder em cada benefício. Servem para
 * o advogado ligar cada prova ao ponto que ela prova (a matriz). NÃO são o texto oficial dos quesitos: por isso a
 * origem é `guia`. O texto oficial entra como modelo novo (origem `cnj`) quando for transcrito e conferido.
 *
 * Bases, a conferir pelo advogado responsável:
 *  - incapacidade: temas do Anexo da Recomendação Conjunta CNJ/AGU/MTPS nº 1/2015 (exame clínico e conclusões);
 *  - pcd: deficiência na LC 142/2013 (impedimento de longo prazo, início e grau) e os sete domínios da avaliação
 *    funcional (IF-Br) da Portaria Interministerial nº 1/2014;
 *  - bpc: impedimento de longo prazo da LOAS (Lei 8.742/1993, art. 20, §§ 2º e 10).
 *
 * Mudar texto = versão nova (`versao` + 1), nunca edição: a matriz guarda a ligação com o id da versão usada.
 */
return [
    'incapacidade' => [
        'I01' => 'Qual doença ou lesão o cliente tem, com o CID, e desde quando foi diagnosticada?',
        'I02' => 'Quais sintomas e limitações a doença causa hoje, no dia a dia e no trabalho?',
        'I03' => 'Qual era a última atividade de trabalho e quais exigências físicas e mentais ela tem?',
        'I04' => 'A doença impede a última atividade? A incapacidade é total ou parcial?',
        'I05' => 'A incapacidade é temporária ou permanente? Há previsão de recuperação?',
        'I06' => 'Desde quando existe a incapacidade (data de início) e em que prova isso se apoia?',
        'I07' => 'Havia incapacidade entre o indeferimento ou a cessação do benefício e a perícia?',
        'I08' => 'O cliente pode fazer outra atividade ou ser reabilitado, considerando idade e escolaridade?',
        'I09' => 'Que tratamentos já fez e faz, com que resposta? A doença piorou ao longo do tempo?',
        'I10' => 'Precisa da ajuda permanente de outra pessoa para as atividades da vida diária?',
        'I11' => 'A doença tem relação com o trabalho ou com acidente?',
        'I12' => 'Que exames, laudos e atestados sustentam as respostas acima?',
    ],
    'pcd' => [
        'D01' => 'Qual impedimento de longo prazo (físico, mental, intelectual ou sensorial) o cliente tem?',
        'D02' => 'Desde quando existe a deficiência, e em que períodos de trabalho ela já estava presente?',
        'D03' => 'Qual o grau da deficiência (leve, moderada ou grave) e o grau variou ao longo do tempo?',
        'D04' => 'Funções sensoriais: limitações para ver, ouvir ou outras percepções.',
        'D05' => 'Comunicação: limitações para falar, entender, ler e escrever.',
        'D06' => 'Mobilidade: limitações para andar, mudar de posição, carregar e usar transporte.',
        'D07' => 'Cuidados pessoais: limitações para se lavar, vestir, comer e cuidar da saúde.',
        'D08' => 'Vida doméstica: limitações para preparar refeições, cuidar da casa e fazer compras.',
        'D09' => 'Educação, trabalho e vida econômica: limitações para estudar, trabalhar e lidar com dinheiro.',
        'D10' => 'Socialização e vida comunitária: limitações para se relacionar e participar da comunidade.',
    ],
    'bpc' => [
        'B01' => 'O impedimento dura ou deve durar pelo menos dois anos?',
        'B02' => 'Que barreiras (ambiente, acesso, apoio) dificultam a participação plena em igualdade de condições?',
    ],
];
