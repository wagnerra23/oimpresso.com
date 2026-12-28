// Aba "Definir": escolhe o produto e preenche mínimo e máximo de cada tamanho e cor em cada loja.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Inline, Stack, Text } from '@/Components/layout';
import { CampoFiltro } from '../../../Relatorios/_shared/CampoFiltro';
import { enviarJson, peca } from '../../_shared/transferencia';
import { celulasMudadas, chave, rascunhoInicial, repetirLinha } from './celulas';
import type { Digitado, GradeDoProduto } from './celulas';

export interface ProdutoDaLista { id: number; nome: string; sku: string; definidos: number }
interface Loja { id: number; nome: string }
interface Props { produtos: ProdutoDaLista[]; grade: GradeDoProduto | null; lojas: Loja[]; busca: string; abrir: (m: { busca?: string; produto?: number }) => void }

export function Definir({ produtos, grade, lojas, busca, abrir }: Props) {
  const [texto, setTexto] = useState(busca);
  return (
    <Stack gap={4}>
      <Inline wrap gap={2} align="end">
        <CampoFiltro rotulo="Produto" largura="w-72">
          <Input aria-label="Buscar produto" value={texto} placeholder="Nome ou SKU" onChange={(e) => setTexto(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && abrir({ busca: texto })} />
        </CampoFiltro>
        <Button variant="outline" size="cowork" onClick={() => abrir({ busca: texto })}>Buscar</Button>
      </Inline>
      {produtos.length === 0 ? <Text size="sm">Nenhum produto com estoque encontrado.</Text> : (
        <Inline wrap gap={2} role="group" aria-label="Produtos">
          {produtos.map((p) => (
            <Button key={p.id} size="sm" variant={p.id === grade?.produto.id ? 'default' : 'outline'} aria-pressed={p.id === grade?.produto.id} title={p.sku} onClick={() => abrir({ produto: p.id })}>
              {p.nome}{p.definidos > 0 ? ` (${p.definidos})` : ''}
            </Button>
          ))}
        </Inline>
      )}
      {grade && <Grade key={grade.produto.id} grade={grade} lojas={lojas} />}
    </Stack>
  );
}

function Grade({ grade, lojas }: { grade: GradeDoProduto; lojas: Loja[] }) {
  const [r, setR] = useState(() => rascunhoInicial(grade));
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const mudou = celulasMudadas(grade, r);
  const mudar = (k: string, campo: keyof Digitado, v: string) => setR({ ...r, [k]: { minimo: r[k]?.minimo ?? '', maximo: r[k]?.maximo ?? '', [campo]: v } });

  const salvar = async () => {
    if (mudou.erro) {
      setAviso({ ok: false, texto: mudou.erro });
      return;
    }
    setOcupado(true);
    try {
      await enviarJson('/loja/minimo-maximo', { celulas: mudou.celulas });
      setAviso({ ok: true, texto: 'Mínimo e máximo gravados.' });
      router.reload({ only: ['grade', 'produtos'] });
    } catch (e) {
      setAviso({ ok: false, texto: e instanceof Error ? e.message : String(e) });
    } finally {
      setOcupado(false);
    }
  };

  return (
    <Stack gap={3} data-contract="grade-minimo-maximo">
      <Text as="h2" size="sm" weight="semibold">{grade.produto.nome}</Text>
      <div className="overflow-x-auto rounded-lg border bg-card">
        <table className="w-full text-[12.5px]">
          <caption className="sr-only">Mínimo e máximo de {grade.produto.nome} por loja</caption>
          <thead className="bg-muted text-[10px] uppercase leading-[1.2] tracking-[.05em] text-muted-foreground">
            <tr>
              <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Tamanho e cor</th>
              {lojas.map((l) => <th key={l.id} scope="col" className="px-[10px] py-[7px] text-left font-semibold">{l.nome}</th>)}
              <th scope="col" className="px-[10px] py-[7px]"><span className="sr-only">Repetir</span></th>
            </tr>
          </thead>
          <tbody>
            {grade.linhas.map((linha) => (
              <tr key={linha.variation_id} className="border-t">
                <th scope="row" className="px-[10px] py-[5px] text-left font-medium whitespace-nowrap">{linha.grade}</th>
                {lojas.map((l) => {
                  const k = chave(l.id, linha.variation_id);
                  const c = linha.lojas[l.id];
                  return (
                    <td key={l.id} className="px-[10px] py-[5px]">
                      <Inline gap={1}>
                        <Input className="w-16! text-right" inputMode="decimal" placeholder="mín." aria-label={`Mínimo de ${linha.grade} em ${l.nome}`} value={r[k]?.minimo ?? ''} onChange={(e) => mudar(k, 'minimo', e.target.value)} />
                        <Input className="w-16! text-right" inputMode="decimal" placeholder="máx." aria-label={`Máximo de ${linha.grade} em ${l.nome}`} value={r[k]?.maximo ?? ''} onChange={(e) => mudar(k, 'maximo', e.target.value)} />
                      </Inline>
                      {c && <span className="text-[11px] text-muted-foreground">tem {peca(c.saldo)} · vendeu {peca(c.vendeu)} em 30 dias</span>}
                    </td>
                  );
                })}
                <td className="px-[10px] py-[5px]">
                  {grade.linhas.length > 1 && (
                    <Button size="sm" variant="ghost" aria-label={`Repetir ${linha.grade} em todos`} onClick={() => setR(repetirLinha(r, grade, linha.variation_id))}>Repetir em todos</Button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <Inline wrap gap={3}>
        <Button disabled={ocupado || (mudou.erro === null && mudou.celulas.length === 0)} onClick={() => { void salvar(); }}>Salvar</Button>
        {aviso && <Text size="sm" role={aviso.ok ? 'status' : 'alert'}>{aviso.texto}</Text>}
        <Text size="xs" tone="muted">Vazio nos dois: esta loja não entra na reposição desse tamanho.</Text>
      </Inline>
    </Stack>
  );
}
