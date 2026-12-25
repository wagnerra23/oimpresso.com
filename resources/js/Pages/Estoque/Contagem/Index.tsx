// Estoque/Contagem/Index — Contagem de estoque (/estoque/contagens). UC-VLOJ-116, 118, 125 e 126.
// Lista das contagens da loja e abertura por setor (categoria, marca, coleção) ou pela sugestão do dia (os itens que
// mais venderam). A loja não fecha para contar. Atrás da chave `contagem_de_estoque` da empresa (desligada: 404).
// REGRA MESTRE: abrir e contar não mexem no saldo; só a aprovação, na tela da contagem.
// Refs: Index.charter.md · Index.casos.md · ADR 0093

import { useState, type ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { toast } from 'sonner';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import { fmtDataBr } from '@/Lib/datetime-br';
import { enviar } from '@/Pages/SellReturn/Ocorrencias/_components/ocorrencia';
import { BASE, SITUACAO, fmtQtd, type Contagem, type Opcao, type Permissoes } from './_components/contagem';

interface Props {
  contagens: (Contagem & { itens: number })[];
  lojas: Opcao[];
  categorias: Opcao[];
  marcas: Opcao[];
  colecoes: string[];
  permissions: Permissoes;
  /** UC-VLOJ-468: contagem rotativa pela curva ABC; ausente com a chave desligada. */
  rotativa?: { loja: Opcao; itens: number[]; classes: { classe: string; prazo: number; total: number; em_dia: number; para_contar: number }[] }[];
}

type OQue = 'tudo' | 'setor' | 'sugestao';

const TODAS = '__todas__';

function NovaContagem({ aberta, inicial, lojas, categorias, marcas, colecoes, rotativa, onFechar }: Omit<Props, 'contagens' | 'permissions'> & { aberta: boolean; inicial: OQue; onFechar: () => void }) {
  const [loja, setLoja] = useState(lojas[0] ? String(lojas[0].id) : '');
  const [oQue, setOQue] = useState<OQue>(inicial);
  const [categoria, setCategoria] = useState(TODAS);
  const [marca, setMarca] = useState(TODAS);
  const [colecao, setColecao] = useState(TODAS);
  const [descricao, setDescricao] = useState('');
  const [enviando, setEnviando] = useState(false);
  const semSetor = oQue === 'setor' && categoria === TODAS && marca === TODAS && colecao === TODAS;

  const abrir = async () => {
    setEnviando(true);
    const setor = oQue === 'setor';
    const r = await enviar<{ contagem: { id: number } }>(BASE, 'POST', {
      location_id: Number(loja),
      descricao: descricao.trim() || null,
      category_id: setor && categoria !== TODAS ? Number(categoria) : null,
      brand_id: setor && marca !== TODAS ? Number(marca) : null,
      colecao: setor && colecao !== TODAS ? colecao : null,
      sugestao: oQue === 'sugestao',
    });
    setEnviando(false);
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    router.visit(`${BASE}/${r.dados.contagem.id}`);
  };

  const escolha = (rotulo: string, valor: string, mudar: (v: string) => void, opcoes: { value: string; label: string }[]) => (
    <Stack gap={1}>
      <Label>{rotulo}</Label>
      <Select value={valor} onValueChange={mudar}>
        <SelectTrigger aria-label={rotulo}>
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value={TODAS}>Todas</SelectItem>
          {opcoes.map((o) => (
            <SelectItem key={o.value} value={o.value}>
              {o.label}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
    </Stack>
  );
  const deOpcoes = (o: Opcao[]) => o.map((x) => ({ value: String(x.id), label: x.nome }));

  return (
    <Sheet open={aberta} onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-md" data-contract="nova-contagem">
        <SheetHeader>
          <SheetTitle>Nova contagem</SheetTitle>
          <SheetDescription>A loja continua vendendo enquanto você conta.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="mt-4">
          <Stack gap={1}>
            <Label>Loja</Label>
            <Select value={loja} onValueChange={setLoja}>
              <SelectTrigger aria-label="Loja da contagem">
                <SelectValue placeholder="Escolha a loja" />
              </SelectTrigger>
              <SelectContent>
                {lojas.map((l) => (
                  <SelectItem key={l.id} value={String(l.id)}>
                    {l.nome}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </Stack>
          <Stack gap={1}>
            <Label>O que contar</Label>
            <Segmented
              value={oQue}
              onValueChange={(v) => setOQue(v as OQue)}
              options={[
                { value: 'setor', label: 'Um setor' },
                { value: 'sugestao', label: rotativa ? 'Lista do dia' : 'Mais vendidos' },
                { value: 'tudo', label: 'Loja inteira' },
              ]}
            />
          </Stack>
          {oQue === 'setor' && (
            <Stack gap={3}>
              {escolha('Categoria', categoria, setCategoria, deOpcoes(categorias))}
              {escolha('Marca', marca, setMarca, deOpcoes(marcas))}
              {colecoes.length > 0 && escolha('Coleção', colecao, setColecao, colecoes.map((c) => ({ value: c, label: c })))}
              {semSetor && <p className="text-xs text-muted-foreground">Escolha ao menos uma categoria, marca ou coleção.</p>}
            </Stack>
          )}
          {oQue === 'sugestao' && (
            <p className="text-sm text-muted-foreground">
              {rotativa
                ? `${rotativa.find((r) => String(r.loja.id) === loja)?.itens.length ?? 0} itens com a contagem vencida nesta loja, os mais atrasados primeiro (até 50 por vez).`
                : 'Os itens que mais venderam nesta loja nos últimos 90 dias (até 50 por vez), sem os que já foram contados nos últimos 7 dias.'}
            </p>
          )}
          <Stack gap={1}>
            <Label htmlFor="cont-desc">Descrição</Label>
            <Input id="cont-desc" value={descricao} maxLength={191} placeholder="Ex.: arara da frente" onChange={(e) => setDescricao(e.target.value)} />
          </Stack>
        </Stack>
        <SheetFooter className="mt-6">
          <Button type="button" disabled={enviando || loja === '' || semSetor} onClick={abrir}>
            Começar a contar
          </Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}

export default function ContagemIndex({ contagens, lojas, categorias, marcas, colecoes, permissions, rotativa }: Props) {
  const [nova, setNova] = useState<OQue | null>(null);

  return (
    <>
      <Head title="Contagem de estoque" />
      <div data-contract="cabecalho">
        <PageHeader
          title="Contagem de estoque"
          subtitle="Conte por setor, com a loja aberta. O saldo só muda quando a diferença é aprovada."
          actions={
            permissions.contar ? (
              <Inline gap={2} wrap>
                <Button type="button" variant="outline" onClick={() => setNova('sugestao')}>
                  {rotativa ? 'Contar a lista do dia' : 'Sugestão do dia'}
                </Button>
                <Button type="button" onClick={() => setNova('setor')}>
                  Nova contagem
                </Button>
              </Inline>
            ) : undefined
          }
        />
      </div>

      {rotativa && rotativa.length > 0 && (
        <div data-contract="rotativa" className="mt-4 px-6">
          <Card>
            <CardContent className="overflow-x-auto p-0">
              <table className="w-full text-sm">
                <caption className="p-3 text-left text-sm text-muted-foreground">Contagem rotativa: o que mais vende é contado a cada 30 dias, o meio a cada 90 e o resto a cada 180.</caption>
                <thead>
                  <tr className="border-b border-border text-left text-xs text-muted-foreground">
                    <th scope="col" className="p-3 font-medium">Loja</th>
                    {rotativa[0]!.classes.map((c) => <th key={c.classe} scope="col" className="p-3 text-right font-medium">{`Classe ${c.classe} em dia`}</th>)}
                    <th scope="col" className="p-3 text-right font-medium">Para contar</th>
                  </tr>
                </thead>
                <tbody>
                  {rotativa.map((r) => (
                    <tr key={r.loja.id} className="border-b border-border last:border-0">
                      <td className="p-3">{r.loja.nome}</td>
                      {r.classes.map((c) => <td key={c.classe} className="p-3 text-right font-mono">{c.em_dia} de {c.total}</td>)}
                      <td className="p-3 text-right font-mono font-semibold">{r.classes.reduce((s, c) => s + c.para_contar, 0)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </CardContent>
          </Card>
        </div>
      )}

      <div data-contract="lista" className="mt-4 px-6 pb-6">
        {contagens.length === 0 ? (
          <EmptyState icon="package" title="Nenhuma contagem ainda" description="Comece pela sugestão do dia: poucos itens, os que mais vendem." />
        ) : (
          <Card>
            <CardContent className="overflow-x-auto p-0">
              <table className="w-full text-sm">
                <caption className="sr-only">Contagens de estoque</caption>
                <thead>
                  <tr className="border-b border-border text-left text-xs text-muted-foreground">
                    <th scope="col" className="p-3 font-medium">Contagem</th>
                    <th scope="col" className="hidden p-3 font-medium sm:table-cell">Loja</th>
                    <th scope="col" className="hidden p-3 font-medium sm:table-cell">Aberta em</th>
                    <th scope="col" className="p-3 text-right font-medium">Itens</th>
                    <th scope="col" className="p-3 font-medium">Situação</th>
                  </tr>
                </thead>
                <tbody>
                  {contagens.map((c) => (
                    <tr key={c.id} className="border-b border-border last:border-0 hover:bg-muted/60">
                      <td className="p-3">
                        <Link href={`${BASE}/${c.id}`} className="font-semibold text-foreground underline-offset-2 hover:underline">
                          #{c.id} · {c.setor}
                        </Link>
                        {c.descricao && <span className="block text-xs text-muted-foreground">{c.descricao}</span>}
                        <span className="block text-xs text-muted-foreground sm:hidden">{c.loja}</span>
                      </td>
                      <td className="hidden p-3 sm:table-cell">{c.loja}</td>
                      <td className="hidden p-3 sm:table-cell">
                        {c.aberta_em ? fmtDataBr(c.aberta_em) : '—'}
                        <span className="block text-xs text-muted-foreground">{c.quem_abriu}</span>
                      </td>
                      <td className="p-3 text-right font-mono">{fmtQtd(c.itens)}</td>
                      <td className="p-3">
                        <Badge variant={SITUACAO[c.status].tom} dot>
                          {SITUACAO[c.status].rotulo}
                        </Badge>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </CardContent>
          </Card>
        )}
      </div>

      {nova !== null && (
        <NovaContagem aberta inicial={nova} lojas={lojas} categorias={categorias} marcas={marcas} colecoes={colecoes} rotativa={rotativa} onFechar={() => setNova(null)} />
      )}
    </>
  );
}

ContagemIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Contagem de estoque" breadcrumbItems={[{ label: 'Estoque' }, { label: 'Contagem' }]}>{page}</AppShellV2>
);
