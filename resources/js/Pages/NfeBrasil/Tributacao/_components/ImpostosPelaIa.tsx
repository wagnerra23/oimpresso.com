/**
 * "Configurar com a IA" (UC-NFTR-111 a 119). A IA propõe o imposto de cada NCM, a empresa olha e manda ao contador, e a
 * proposta só vira regra quando ele aceita. Aqui não há botão de aprovar, e nenhum percentual é calculado na tela.
 */
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';

import { Inline } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';

interface Situacao { caso: string; cfop: string | null; codigo: string | null; icms: number | null; difal: number | null; aviso: string | null }
interface Proposta {
  id: number; ncm: string; confianca: number; motivo: string; status: 'pendente' | 'ajuste_pedido'; comentario: string | null;
  mudancas: Record<string, [unknown, unknown]>; situacoes: Situacao[]; perguntas: string[]; base_legal: string; produtos: number; uf: string; so_pergunta: boolean;
}
interface Corrigir { id: number | null; ncm: string; motivo: string; total: number; produtos: Array<{ id: number; nome: string }> }
interface OutraNota { nota: string; sentido: string; cfop: string; imposto: string }
interface Painel { pro: boolean; propostas: Proposta[]; corrigir: Corrigir[]; outras_notas: OutraNota[]; faltam: number; sem_ncm: number; criadas?: number; iguais?: number; cadastro?: number }

const ROTA = '/nfe-brasil/tributacao/proposta-ia';
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const pct = (v: number | null) => (v === null ? '—' : `${(v * 100).toLocaleString('pt-BR', { maximumFractionDigits: 2 })}%`);
const ncmComPonto = (n: string) => `${n.slice(0, 4)}.${n.slice(4, 6)}.${n.slice(6)}`;
const plural = (n: number, um: string, varios: string) => `${n} ${n === 1 ? um : varios}`;

const ROTULO: Record<string, string> = {
  cfop: 'CFOP', csosn: 'CSOSN', cst: 'CST do ICMS', aliquota_icms: 'ICMS', aliquota_pis: 'PIS', aliquota_cofins: 'Cofins', aliquota_ipi: 'IPI', mva: 'MVA', cst_pis: 'CST do PIS', cst_cofins: 'CST da Cofins',
  c_class_trib: 'Classificação do IBS e da CBS', cst_ibs: 'CST do IBS', cst_cbs: 'CST da CBS', aliquota_ibs: 'IBS', aliquota_cbs: 'CBS', fora_do_estado: 'Venda para outro estado',
};

function resultado(j: Painel): string {
  const partes = [
    j.criadas ? `${plural(j.criadas, 'item pronto', 'itens prontos')} para o contador.` : '',
    j.cadastro ? `${plural(j.cadastro, 'NCM', 'NCMs')} para corrigir no cadastro.` : '',
  ].filter(Boolean);
  return partes.length > 0 ? partes.join(' ') : 'O que a IA olhou já está como ela proporia.';
}

function valor(campo: string, v: unknown): string {
  if (v === null || v === undefined || v === '') return '—';
  if (campo === 'fora_do_estado') return 'segue a tabela do Senado';
  return campo.startsWith('aliquota_') || campo === 'mva' ? pct(Number(v)) : String(v);
}

export default function ImpostosPelaIa() {
  const [p, setP] = useState<Painel | null>(null);
  const [falhou, setFalhou] = useState(false);
  const [ocupado, setOcupado] = useState<'gerar' | number | null>(null);
  const [erro, setErro] = useState<string | null>(null);

  const carregar = useCallback(() => {
    fetch(ROTA, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
      .then((j: Painel) => { setP(j); setFalhou(false); })
      .catch(() => setFalhou(true));
  }, []);
  useEffect(carregar, [carregar]);

  const mandar = async (url: string, quem: 'gerar' | number, pronto: (j: Painel) => string) => {
    setOcupado(quem);
    setErro(null);
    try {
      const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
      const j = await r.json().catch(() => null);
      if (!r.ok) {
        setErro(j?.errors ? (Object.values(j.errors)[0] as string[])[0] ?? null : j?.message ?? 'Não deu certo agora. Nada mudou. Tente de novo.');
        return;
      }
      setP(j);
      toast.success(pronto(j));
    } catch {
      setErro('Sem conexão. Recarregue a página para ver se a proposta chegou.');
    } finally {
      setOcupado(null);
    }
  };

  if (falhou && !p) return null;
  const abertas = p?.propostas ?? [];
  const corrigir = p?.corrigir ?? [];

  return (
    <Card id="impostos-ia" data-contract="impostos-pela-ia">
      <CardHeader className="pb-3">
        <CardTitle className="text-base"><Inline gap={2} align="center">Impostos pela IA <Badge variant="outline">Jana Pro</Badge></Inline></CardTitle>
      </CardHeader>
      <CardContent className="space-y-3 text-sm">
        <p>A IA olha os seus produtos e propõe o imposto de cada NCM. Nada muda nas suas notas até o contador aprovar.</p>

        {p && !p.pro && (
          <Inline gap={2} align="center"><span>Esta função faz parte do Jana Pro.</span><Button asChild size="sm"><a href="/ia/pro">Conhecer o Jana Pro</a></Button></Inline>
        )}
        {p?.pro && (
          <Inline gap={2} align="center">
            <Button type="button" variant={abertas.length > 0 ? 'outline' : 'default'} disabled={ocupado !== null || p.faltam === 0}
              onClick={() => void mandar(ROTA, 'gerar', resultado)}>
              {ocupado === 'gerar' ? 'A IA está olhando os produtos…' : abertas.length > 0 ? 'Propor os próximos' : 'Configurar com a IA'}
            </Button>
            <span className="text-muted-foreground">{p.faltam === 0 ? 'Todos os NCMs já foram olhados.' : `${plural(p.faltam, 'NCM', 'NCMs')} para olhar.`}</span>
          </Inline>
        )}
        {ocupado === 'gerar' && <p role="status">Pode levar até dois minutos. Fique nesta página.</p>}
        {erro && <p role="alert" className="text-destructive">{erro}</p>}
        {(p?.sem_ncm ?? 0) > 0 && <p className="text-muted-foreground">{plural(p!.sem_ncm, 'produto está', 'produtos estão')} sem NCM e não {p!.sem_ncm === 1 ? 'entra' : 'entram'} na proposta.</p>}

        {corrigir.length > 0 && (
          <section aria-label="Corrija no cadastro" className="space-y-2">
            <p><strong>Corrija no cadastro: {plural(corrigir.length, 'NCM', 'NCMs')}.</strong> Eles não vão para o contador. Abra o produto e troque o NCM.</p>
            <ul className="divide-y divide-border rounded-md border border-border">
              {corrigir.map((c) => (
                <li key={c.ncm} className="space-y-2 p-3">
                  <p><strong>NCM {ncmComPonto(c.ncm)}</strong> · {c.motivo}</p>
                  <p>{c.produtos.map((x, i) => <span key={x.id}>{i > 0 && ', '}<a className="underline" href={`/products/${x.id}/edit`}>{x.nome}</a></span>)}
                    {c.total > c.produtos.length && ` e mais ${c.total - c.produtos.length}`}</p>
                  {c.id !== null && (
                    <Button type="button" size="sm" variant="outline" disabled={ocupado !== null} aria-label={`O NCM ${ncmComPonto(c.ncm)} está certo`}
                      onClick={() => void mandar(`${ROTA}/${c.id}/tirar`, c.id!, () => 'Certo. Este NCM volta no próximo pedido à IA.')}>
                      O NCM está certo
                    </Button>
                  )}
                </li>
              ))}
            </ul>
          </section>
        )}

        {abertas.length > 0 && (
          <>
            <p><strong>{plural(abertas.length, 'item espera', 'itens esperam')} o contador.</strong> <a className="underline" href="#contador">Enviar para o contador aprovar</a></p>
            <ul className="divide-y divide-border rounded-md border border-border">
              {abertas.map((x) => (
                <li key={x.id} className="p-3">
                  <details>
                    <summary className="cursor-pointer">
                      <strong>NCM {ncmComPonto(x.ncm)}</strong> · {plural(x.produtos, 'produto', 'produtos')}
                      {x.so_pergunta ? ' · pergunta para o contador' : x.perguntas.length > 0 ? ' · proposta com pergunta' : ' · proposta'}
                      {x.status === 'ajuste_pedido' && ' · o contador respondeu'}
                    </summary>
                    <div className="mt-2 space-y-2">
                      <p>{x.motivo}</p>
                      {x.base_legal && <p className="text-muted-foreground">Base citada pela IA, para o contador conferir: {x.base_legal}</p>}
                      {x.perguntas.map((t) => <p key={t} className="text-warning-fg">{t}</p>)}
                      {x.comentario && <p>O contador escreveu: “{x.comentario}”</p>}
                      {Object.keys(x.mudancas).length > 0 && (
                        <div className="overflow-x-auto">
                          <table className="w-full text-xs">
                            <thead><tr className="text-left"><th scope="col">Campo</th><th scope="col">Hoje</th><th scope="col">Proposta</th></tr></thead>
                            <tbody>{Object.entries(x.mudancas).filter(([c]) => ROTULO[c]).map(([c, [de, para]]) => <tr key={c}><td>{ROTULO[c]}</td><td>{valor(c, de)}</td><td>{valor(c, para)}</td></tr>)}</tbody>
                          </table>
                        </div>
                      )}
                      {x.situacoes.length > 0 && (
                        <div className="overflow-x-auto">
                          <table className="w-full text-xs">
                            <caption className="text-left font-medium">Como a venda sai</caption>
                            <thead><tr className="text-left"><th scope="col">Quem compra</th><th scope="col">CFOP</th><th scope="col">CST ou CSOSN</th><th scope="col">ICMS</th><th scope="col">DIFAL</th></tr></thead>
                            <tbody>
                              {x.situacoes.map((s) => (
                                <tr key={s.caso}><td>{s.caso}</td>{s.aviso
                                  ? <td colSpan={4} className="text-destructive">{s.aviso}</td>
                                  : <><td>{s.cfop}</td><td>{s.codigo}</td><td>{pct(s.icms)}</td><td>{pct(s.difal)}</td></>}</tr>
                              ))}
                            </tbody>
                          </table>
                        </div>
                      )}
                      <Button type="button" size="sm" variant="outline" disabled={ocupado !== null} aria-label={`Tirar o NCM ${ncmComPonto(x.ncm)} da proposta`}
                        onClick={() => void mandar(`${ROTA}/${x.id}/tirar`, x.id, () => 'Tirado da proposta e da lista do contador.')}>
                        Tirar da proposta
                      </Button>
                    </div>
                  </details>
                </li>
              ))}
            </ul>
          </>
        )}

        {p && (
          <details>
            <summary className="cursor-pointer">Devolução, entrada, bonificação e as outras notas: de onde vem o imposto</summary>
            <div className="mt-2 overflow-x-auto">
              <table className="w-full text-xs">
                <thead><tr className="text-left"><th scope="col">Nota</th><th scope="col">Tipo</th><th scope="col">CFOP</th><th scope="col">De onde vem o imposto</th></tr></thead>
                <tbody>{p.outras_notas.map((o) => <tr key={o.nota}><td>{o.nota}</td><td>{o.sentido}</td><td>{o.cfop}</td><td>{o.imposto}</td></tr>)}</tbody>
              </table>
            </div>
          </details>
        )}
      </CardContent>
    </Card>
  );
}
