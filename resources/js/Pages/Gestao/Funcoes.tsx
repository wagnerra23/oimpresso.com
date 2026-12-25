// Gestao/Funcoes — liga e desliga as funções da gestão na empresa. Tudo nasce desligado.
import type { ReactNode } from 'react';
import { router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { brl, diaMesAno } from './_components/formatos';
import { Bloco, CorpoDaGestao, FormularioDaGestao, RecusaDaGestao, TabelaDaGestao } from './_components/gestao';

interface Funcao { chave: string; nome: string; ajuda: string; ligada: boolean }
interface Acesso { id: number; nome: string; conjuntos: string[]; expira_em: string; usado_em: string | null }
interface Props {
  funcoes: Funcao[]; tem_pessoas?: boolean; limite?: number | null; conjuntos?: Record<string, string>; errors?: Record<string, string>;
  /** Acessos de planilha e BI; null = função desligada. */
  acessos?: Acesso[] | null;
  /** A chave recém-criada: só vem uma vez. */
  chave_nova?: string | null;
}

export default function Funcoes({ funcoes, tem_pessoas, limite, acessos, conjuntos = {}, chave_nova, errors }: Props) {
  const { pedir, dialogo } = useConfirmarAcao();
  const mudar = (chave: string, ligada: boolean) => router.post('/gestao/funcoes', { chave, ligada }, { preserveScroll: true });
  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader title="Funções da gestão" subtitle="Cada uma só aparece depois de ligada" below={<ModuleTabs modulo="Gestão" />} />
      </div>
      <CorpoDaGestao>
        <RecusaDaGestao errors={errors} />
        <Stack asChild gap={0} className="divide-y rounded-lg border bg-card" data-contract="funcoes">
          <ul>
            {funcoes.map((f) => (
              <Inline asChild key={f.chave} align="start" gap={3} className="px-4 py-3">
                <li>
                  <Switch id={`f-${f.chave}`} checked={f.ligada} onCheckedChange={(v) => mudar(f.chave, v)} aria-describedby={`f-${f.chave}-a`} />
                  <Stack gap={1}>
                    <Label variant="shadcn" htmlFor={`f-${f.chave}`} className="cursor-pointer">{f.nome}</Label>
                    <p id={`f-${f.chave}-a`} className="m-0 text-xs text-muted-foreground">{f.ajuda}</p>
                  </Stack>
                </li>
              </Inline>
            ))}
          </ul>
        </Stack>
        <Stack gap={4}>
          {tem_pessoas && (
            <Bloco titulo="Limite do primeiro aprovador" ancora="limite" acao={
              <FormularioDaGestao botao="Mudar" titulo="Limite do primeiro aprovador" descricao="Acima deste valor, o pedido segue para o responsável do setor de cima. Em branco, o primeiro resolve qualquer valor." url="/gestao/limite"
                campos={[{ nome: 'limite', rotulo: 'Até quanto', tipo: 'numero', opcional: true, inicial: limite == null ? '' : String(limite) }]} />
            }>
              <p className="text-sm">{limite == null ? 'Sem limite: o responsável do setor resolve qualquer valor.' : `O responsável do setor resolve até ${brl(limite)}.`}</p>
            </Bloco>
          )}
          {acessos && (
            <Bloco titulo="Acessos para planilha e BI" ancora="acessos" acao={
              <FormularioDaGestao botao="Novo acesso" titulo="Novo acesso só de leitura" descricao="Salário, ponto e ficha de pessoa não saem por aqui." url="/gestao/acessos"
                campos={[{ nome: 'nome', rotulo: 'Quem vai usar', ajuda: 'Exemplo: planilha do contador' }, ...Object.entries(conjuntos).map(([nome, rotulo]) => ({ nome, rotulo, tipo: 'sim' as const, opcional: true })), { nome: 'dias', rotulo: 'Vale por quantos dias', tipo: 'numero', inicial: '90' }]}
                arruma={(v) => ({ nome: v.nome, dias: v.dias, conjuntos: Object.keys(conjuntos).filter((c) => v[c] === true) })} />
            }>
              {chave_nova && <p role="status" className="mb-3 break-all rounded-md border px-3 py-2 text-sm">Chave do acesso, que não aparece de novo: <code className="select-all font-mono">{chave_nova}</code></p>}
              <TabelaDaGestao linhas={acessos} chave={(a) => a.id} vazio="Nenhum acesso criado." colunas={[
                { titulo: 'Quem usa', valor: (a) => a.nome }, { titulo: 'Lê', valor: (a) => a.conjuntos.map((c) => conjuntos[c] ?? c).join(', ') }, { titulo: 'Vale até', valor: (a) => diaMesAno(a.expira_em) }, { titulo: 'Último uso', valor: (a) => (a.usado_em ? diaMesAno(a.usado_em) : 'Nunca') },
                { titulo: 'Ação', direita: true, valor: (a) => <Button type="button" size="sm" variant="outline" onClick={() => pedir({ titulo: `Cortar o acesso de ${a.nome}?`, descricao: 'A ferramenta para de ler na hora. Para voltar, crie outro.', rotuloConfirmar: 'Cortar', onConfirmar: () => router.delete(`/gestao/acessos/${a.id}`, { preserveScroll: true }) })}>Cortar</Button> },
              ]} />
              <p className="pt-2 text-xs text-muted-foreground">Endereço: /gestao/dados/vendas.csv, /gestao/dados/lucro_por_cliente.csv e /gestao/dados/metas.csv, com de e ate no formato 2026-11-01. A chave vai no cabeçalho Authorization (Bearer) ou, se a planilha não aceitar, no fim do endereço em chave=.</p>
            </Bloco>
          )}
        </Stack>
      </CorpoDaGestao>
      {dialogo}
    </>
  );
}

Funcoes.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
