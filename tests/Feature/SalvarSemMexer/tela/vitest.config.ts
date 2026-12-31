// Desenha a tela de verdade para tests/Feature/SalvarSemMexer. Quem chama é o Pest (tests/Support/TelaDeVerdade.php).
import { fileURLToPath } from 'node:url';
import { mergeConfig } from 'vitest/config';
import base from '../../../../vitest.config';

const raiz = fileURLToPath(new URL('../../../../', import.meta.url));

export default mergeConfig(base, {
  root: raiz,
  test: {
    include: ['tests/Feature/SalvarSemMexer/tela/salvar.tela.tsx'],
    environmentOptions: { jsdom: { url: 'http://localhost/' } },
    testTimeout: 600_000,
    hookTimeout: 60_000,
  },
});
