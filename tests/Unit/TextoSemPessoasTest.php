<?php

declare(strict_types=1);
// Cobre UC-CLIGES-32, UC-CAPTX-11 e UC-JURG-31: o que vai para a IA não identifica ninguém. Tudo aqui é fictício.

use App\Support\Privacy\TextoSemPessoas;

uses(Tests\TestCase::class);

$limpar = fn (string $t, array $nomes = [], array $numeros = [], bool $ditado = false) => app(TextoSemPessoas::class)->limpar($t, $nomes, $numeros, [], $ditado);

dataset('textos que identificam', [
    // captação
    ['Atendemos Zenilda Moura, com fibromialgia, que mora na Rua das Acácias, 120, apto 3, bairro Centro.', ['Zenilda', 'Moura', 'Acácias', '120', 'Centro'], ['fibromialgia']],
    ['A voluntária Creuza veio com João e Zoraide. RG 4.555.666 SSP/SC, fone 48 9 9111 2233.', ['Creuza', 'João', 'Zoraide', '4.555', '9111', '2233'], ['voluntária']], // número fictício de teste # pii-allowlist
    ['CPF 529 982 247 25, nascida em 03/05/1980 e conta 12345-6, agência 0987.', ['529', '982', '1980', '12345', '0987'], ['nascida em']], // número fictício de teste # pii-allowlist
    // jurídico
    ['A autora CONCEIÇÃO DE JESUS BRUM, esposa de Genésio Tolentino, pediu a revisão.', ['CONCEI', 'JESUS', 'BRUM', 'Gen', 'Tolentino'], ['pediu a revisão']],
    ['MARIA DAS DORES PEREIRA e o marido Deoclécio assinaram. Nascido em 3 de maio de 1961.', ['MARIA', 'DORES', 'PEREIRA', 'Deocl', '1961'], ['assinaram']],
    ['Processo 5001234-56.2026.8.24.0075, OAB/SC 12345, Av. Marcolino Cabral 1000, casa 2.', ['5001234', '12345', 'Marcolino', '1000'], ['Processo']],
    ['O perito Dr. Wanderlei Bittencourt e a testemunha Ivonete foram ouvidos.', ['Wanderlei', 'Bittencourt', 'Ivonete'], ['foram ouvidos']],
    ['PACIENTE JOANA SOUZA RELATA DOR LOMBAR HÁ TRÊS MESES', ['JOANA', 'SOUZA'], ['DOR LOMBAR HÁ TRÊS MESES']],
    // mais de um nome no texto em maiúsculas; a mãe sai também quando o nome não é comum
    ['MARIA APARECIDA SOUZA MÃE DE JOÃO PEREIRA LIMA RELATA DOR', ['MARIA', 'APARECIDA', 'SOUZA', 'JOÃO', 'PEREIRA', 'LIMA'], ['MÃE DE', 'RELATA DOR']],
    ['PACIENTE VEIO COM A FILHA GERTRUDES TOLENTINO E SENTE FADIGA', ['GERTRUDES', 'TOLENTINO'], ['SENTE FADIGA']],
    ['CARLOS A. LIMA E GENOVEVA PEDIRAM A REVISÃO', ['CARLOS', 'LIMA', 'GENOVEVA'], ['REVISÃO']],
    // letra no meio do nome
    ['Compareceu Neuza M. Prates, e o laudo é de Carlos A. Lima.', ['Neuza', 'Prates', 'Carlos', 'Lima'], ['Compareceu', 'o laudo é de']],
    // primeiro nome sozinho, sem palavra de parentesco
    ['Hoje Thayná chegou com Marilda. Kauã faltou, Dirceu e Odete remarcaram.', ['Thayn', 'Marilda', 'Kau', 'Dirceu', 'Odete'], ['faltou', 'remarcaram']],
    // tudo em minúsculas
    ['a joana souza relatou que o marido dirceu pereira ajuda e que mora na rua das flores, 120', ['joana', 'souza', 'dirceu', 'pereira', 'flores', '120'], ['relatou que', 'ajuda']],
    ['CPF 529.982.247/25, e-mail fulana.teste @ exemplo.com.br e fone 4 8 9 9 1 1 1 2 2 3 3.', ['529', '247/25', 'fulana', 'exemplo', '4 8 9', '2 3 3'], ['CPF', 'fone']], // número fictício de teste # pii-allowlist
]);

it('UC-CLIGES-32 UC-CAPTX-11 UC-JURG-31 · tira nome conhecido ou não, endereço, nascimento, documento, conta e telefone', function (string $texto, array $some, array $fica) use ($limpar) {
    $limpo = $limpar($texto);
    foreach ($some as $x) {
        expect($limpo)->not->toContain($x);
    }
    foreach ($fica as $x) {
        expect($limpo)->toContain($x);
    }
})->with('textos que identificam');

it('UC-JURG-31 · nome do cliente e da outra parte, em maiúsculas, sem acento ou só o sobrenome, vira a marca de cada um', function () use ($limpar) {
    $limpo = $limpar('JOSÉ ANTÔNIO LUZ comprou de Jose Antonio Luz? Antônio reclamou. A Comércio Fictício Ltda negou, e Luz recorreu.', ['Jose Antônio Luz' => '[cliente]', 'Comércio Fictício Ltda' => '[parte contrária]']);
    expect($limpo)->toBe('[cliente] comprou de [cliente]? [cliente] reclamou. A [parte contrária] negou, e [cliente] recorreu.');
});

it('UC-CLIGES-32 UC-JURG-31 · o que não é gente fica: lei, órgão, valor, medida, teste e cidade', function (string $texto) use ($limpar) {
    expect($limpar($texto))->toBe($texto);
})->with([
    'Nos termos do Código de Defesa do Consumidor e da Lei 8.213/91, art. 42, o Superior Tribunal de Justiça decidiu.',
    'O valor da causa é R$ '.'1.234.567,89, com multa de 2.500,00 desde 03/02/2027.', // valor fictício de teste
    'Teste de Lasègue negativo. Escala de Borg 5. Síndrome de Down no irmão. Dor caiu de 7 para 4, PA 120 por 80.',
    'O Ministério Público e a Prefeitura de Tubarão assinaram com a Associação Girassóis em Santa Catarina.',
    'Realizou Pilates e alongamento. Paciente relata melhora. Hoje fez 3 séries de 12.',
    'A conta de luz de março chegou e o contrato 3 foi revisto.',
    'Paciente com Dor Crônica e Fadiga. Suspeita de Lúpus Eritematoso Sistêmico e Artrite Reumatoide.',
    'A paciente caminha na rua com dor há 30 dias, usa blusa rosa e já foi a são paulo. Notas 7 6 5 4 3.',
    'PACIENTE RELATA DOR CRÔNICA NO OMBRO E FADIGA HÁ 3 MESES',
]);

it('UC-CLIGES-32 · no ditado, a parte do nome escrita em minúsculas também sai', function () use ($limpar) {
    expect($limpar('a joana de sá disse que a joana melhorou. Está sã e salva.', ['Joana de Sá Prates' => '[paciente]'], [], true))->not->toContain('joana')->toContain('sã e salva');
});
