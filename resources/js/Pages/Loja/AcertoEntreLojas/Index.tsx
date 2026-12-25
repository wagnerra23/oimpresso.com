// Loja/AcertoEntreLojas — Quanto uma loja deve à outra (/loja/acerto-entre-lojas), UC-VLOJ-670 a 679. Chave `acerto_entre_lojas`.
// Só registro gerencial: não lança dinheiro nem título. A conta é toda do servidor.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { Dia } from '../_shared/Filtros';
import Tabela from '../_shared/Tabela';
import { brl, dia, primeiroErro } from '../_shared/texto';

export interface Operacao { tipo: string; dia: string; documento: string; deve: string; recebe: string; valor: number; depois: boolean }
export interface Par { id: string; deve: string; recebe: string; valor: number; linhas: Operacao[] }
export interface Acerto { id: number; de: string; ate: string; quem: string | null; quando: string; operacoes: number; desfaz: boolean }
export interface AcertoProps {
  filtros: { de: string; ate: string; ver: number | null; mesmo_cnpj: boolean }; inicioFixo: boolean; hoje: string; aberto: boolean; acertos: Acerto[]; podeAcertar: boolean;
  resumo: { pares: Par[]; lojas: { nome: string; cnpj: string; saldo: number }[]; soma: number; escondidas: number; umCnpjSo: boolean; semCnpj?: boolean; tipos: Record<string, string> };
  fechar: { operacoes: number; movimentado: number } | null;
}

const operacoes = (n: number) => (n === 1 ? '1 operação' : `${n} operações`);

function ParDeLojas({ par, tipos }: { par: Par; tipos: Record<string, string> }) {
  return (
    <details className="rounded-lg border">
      <summary className="cursor-pointer p-4">
        <span className="text-sm">{par.valor === 0 ? <>{par.deve} e {par.recebe} estão quites</> : <>{par.deve} deve a {par.recebe} <strong className="font-mono">{brl(par.valor)}</strong></>}</span>
        <span className="ml-2 text-xs text-muted-foreground">{operacoes(par.linhas.length)}</span>
      </summary>
      <div className="px-4 pb-4">
        <Tabela legenda={`Operações entre ${par.deve} e ${par.recebe}`} linhas={par.linhas} chave={(_, i) => i} colunas={[
          { titulo: 'Dia', ver: (l) => dia(l.dia) },
          { titulo: 'O que houve', ver: (l) => <>{tipos[l.tipo] ?? l.tipo}<span className="block text-muted-foreground">{l.documento}</span>{l.depois && <Badge variant="warning">Chegou depois do acerto</Badge>}</> },
          { titulo: 'Deve', ver: (l) => l.deve }, { titulo: 'Recebe', ver: (l) => l.recebe }, { titulo: 'Valor', numero: true, ver: (l) => brl(l.valor) },
        ]} />
      </div>
    </details>
  );
}

export default function AcertoEntreLojas({ filtros, inicioFixo, hoje, aberto, acertos, podeAcertar, resumo, fechar }: AcertoProps) {
  const [confirmando, setConfirmando] = useState(false);
  const [desfazendo, setDesfazendo] = useState<number | null>(null);
  const [erro, setErro] = useState('');
  const [aviso, setAviso] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const ir = (m: Partial<Record<'de' | 'ate' | 'ver' | 'mesmo_cnpj', string | number | null>>) => {
    setConfirmando(false); setErro(''); setAviso('');
    const f = { de: inicioFixo ? null : filtros.de, ate: aberto ? filtros.ate : null, ver: filtros.ver, mesmo_cnpj: filtros.mesmo_cnpj ? 1 : null, ...m };
    router.get('/loja/acerto-entre-lojas', Object.fromEntries(Object.entries(f).filter(([, v]) => v !== null)) as Record<string, string | number>, { preserveScroll: true, preserveState: true });
  };

  async function gravar(url: string, corpo: Record<string, unknown>, feito: string, some = false) {
    setOcupado(true); setErro('');
    const r = await enviarJson(url, corpo);
    setOcupado(false); setConfirmando(false); setDesfazendo(null);
    if (!r.ok) { setErro(primeiroErro(r.erros)); return; }
    // O acerto desfeito não tem mais página própria: volta para o que está aberto.
    if (some) router.get('/loja/acerto-entre-lojas', filtros.mesmo_cnpj ? { mesmo_cnpj: 1 } : {}, { preserveScroll: true, preserveState: true });
    else router.reload();
    setAviso(feito);
  }

  return (
    <>
      <Head title="Acerto entre lojas" />
      <PageHeader title="Acerto entre lojas" subtitle="Quanto uma loja deve à outra por parcela, troca ou vale feito fora dela. É só o registro: nenhum dinheiro muda de lugar aqui." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {aviso && <p role="status" className="text-sm">{aviso}</p>}
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}

        {aberto
          ? (
            <Inline gap={3} align="end" wrap>
              {!inicioFixo && <Dia rotulo="De" valor={filtros.de} max={filtros.ate} mudar={(de) => ir({ de })} />}
              <Dia rotulo="Até" valor={filtros.ate} max={hoje} mudar={(ate) => ir({ ate })} />
              <Inline gap={2} align="center" className="h-9"><Checkbox id="mesmo-cnpj" checked={filtros.mesmo_cnpj} onCheckedChange={(v) => ir({ mesmo_cnpj: v === true ? 1 : null })} /><Label htmlFor="mesmo-cnpj">Mostrar cada loja, mesmo com o mesmo CNPJ</Label></Inline>
            </Inline>
          )
          : <Inline gap={3} align="center" wrap><p className="text-sm">Acerto de {dia(filtros.de)} a {dia(filtros.ate)}, já fechado.</p><Button size="sm" variant="outline" onClick={() => ir({ ver: null, ate: null })}>Voltar ao que está aberto</Button></Inline>}

        {resumo.pares.length === 0
          ? <EmptyState icon="scale" title="Nenhuma loja deve a outra" description={resumo.semCnpj ? 'Nenhuma loja tem CNPJ no cadastro. Marque "Mostrar cada loja" para ver entre elas, ou preencha o CNPJ de cada uma.' : resumo.umCnpjSo ? 'Todas as lojas têm o mesmo CNPJ. Marque "Mostrar cada loja" para ver entre elas.' : 'Aparece aqui a parcela, a troca ou o vale que uma loja fez por outra.'} />
          : <Stack gap={2} align="stretch">{resumo.pares.map((p) => <ParDeLojas key={p.id} par={p} tipos={resumo.tipos} />)}</Stack>}

        {resumo.escondidas > 0 && <p className="text-xs text-muted-foreground">{operacoes(resumo.escondidas)} entre lojas do mesmo CNPJ {resumo.escondidas === 1 ? 'não aparece' : 'não aparecem'}. Marque &quot;Mostrar cada loja&quot; para ver.</p>}

        {resumo.lojas.length > 0 && (
          <Stack gap={2} align="stretch">
            <h2 className="text-base font-semibold">Saldo de cada uma</h2>
            <Tabela legenda="Saldo de cada loja" linhas={resumo.lojas} chave={(l) => l.nome} colunas={[
              { titulo: 'Loja', ver: (l) => <>{l.nome}<span className="block text-muted-foreground">{l.cnpj}</span></> },
              { titulo: 'Saldo', numero: true, ver: (l) => <span className={l.saldo < 0 ? 'text-destructive' : ''}>{l.saldo < 0 ? 'deve ' : l.saldo > 0 ? 'recebe ' : ''}{brl(Math.abs(l.saldo))}</span> },
            ]} />
            <p className="text-xs text-muted-foreground">Conferência: a soma de todos os saldos é {brl(resumo.soma)}.</p>
          </Stack>
        )}

        {aberto && podeAcertar && fechar !== null && fechar.operacoes > 0 && (
          confirmando
            ? (
              <Stack gap={2} align="start" className="rounded-lg border p-4">
                <p className="text-sm">Fecha {operacoes(fechar.operacoes)} até {dia(filtros.ate)}, de todas as lojas, {brl(fechar.movimentado)} no total. O que chegar depois entra no próximo acerto.</p>
                <Inline gap={2} wrap>
                  <Button disabled={ocupado} onClick={() => void gravar('/loja/acerto-entre-lojas', { de: filtros.de, ate: filtros.ate, operacoes: fechar.operacoes, movimentado: fechar.movimentado }, `Acertado até ${dia(filtros.ate)}.`)}>{ocupado ? 'Gravando…' : 'Confirmar acerto'}</Button>
                  <Button variant="outline" disabled={ocupado} onClick={() => setConfirmando(false)}>Voltar</Button>
                </Inline>
              </Stack>
            )
            : <Inline><Button onClick={() => { setErro(''); setAviso(''); setConfirmando(true); }}>Acertar</Button></Inline>
        )}
        {aberto && !podeAcertar && <p className="text-xs text-muted-foreground">Você vê o que envolve as suas lojas. Quem fecha o acerto é quem tem acesso a todas.</p>}

        {acertos.length > 0 && (
          <Stack gap={2} align="stretch">
            <h2 className="text-base font-semibold">Acertos feitos</h2>
            <ul className="divide-y divide-border rounded-lg border">
              {acertos.map((a) => (
                <li key={a.id} className="p-4">
                  <Inline gap={3} justify="between" wrap>
                    <Stack gap={0} align="start">
                      <span className="text-sm font-medium">{dia(a.de)} a {dia(a.ate)}</span>
                      <span className="text-xs text-muted-foreground">{operacoes(a.operacoes)}, por {a.quem ?? 'pessoa removida'} em {dia(a.quando)}</span>
                    </Stack>
                    <Inline gap={2} wrap>
                      {filtros.ver !== a.id && <Button size="sm" variant="outline" aria-label={`Ver o acerto até ${dia(a.ate)}`} onClick={() => ir({ ver: a.id, de: null, ate: null })}>Ver</Button>}
                      {a.desfaz && podeAcertar && (desfazendo === a.id
                        ? <><Button size="sm" variant="destructive" disabled={ocupado} onClick={() => void gravar(`/loja/acerto-entre-lojas/${a.id}/desfazer`, {}, 'Acerto desfeito. As operações voltaram a ficar abertas.', filtros.ver === a.id)}>Confirmar</Button><Button size="sm" variant="ghost" onClick={() => setDesfazendo(null)}>Não</Button></>
                        : <Button size="sm" variant="outline" aria-label={`Desfazer o acerto até ${dia(a.ate)}`} onClick={() => { setErro(''); setAviso(''); setDesfazendo(a.id); }}>Desfazer</Button>)}
                    </Inline>
                  </Inline>
                </li>
              ))}
            </ul>
          </Stack>
        )}
      </Stack>
    </>
  );
}

AcertoEntreLojas.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
