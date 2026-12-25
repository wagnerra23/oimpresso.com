<?php

// O sistema procura a frase no idioma da empresa e, sem ela, aqui (`fallback_locale`). Sem este
// arquivo a página de sem acesso mostrava a chave crua. O módulo só tem texto em português.
return require __DIR__.'/../pt-BR/terapiaocupacional.php';
