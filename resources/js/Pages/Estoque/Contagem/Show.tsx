// Estoque/Contagem/Show — uma contagem (/estoque/contagens/{id}). UC-VLOJ-117, 119 a 125, 128 e 129.
// Aberta: o campo recebe o leitor (código + Enter) e soma na peça; dá para corrigir o número, contar de novo e dizer
// que as peças não lidas são zero. Fechada: quem aprova vê falta e sobra, manda recontar ou aprova.
// Quem só conta não recebe o saldo do sistema (o servidor não manda).
// REGRA MESTRE: a tela só lê e envia; quem mexe no saldo é o ContagemInventarioService::aprovar.
// Refs: Show.charter.md · Show.casos.md · ADR 0093

import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Camera, RotateCcw } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import KpiCard from '@/Components/shared/KpiCard';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid, Inline, Stack } from '@/Components/layout';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { dadosDaTela } from '@/Lib/dados-da-tela';
import { enviar, fmtBRL } from '@/Pages/SellReturn/Ocorrencias/_components/ocorrencia';
import { lerNumero, novaChave } from '@/Pages/Sells/Consignacao/_components/consignacao';
import LeitorDeCodigo from './_components/LeitorDeCodigo';
import LeituraRfid from './_components/LeituraRfid';
import { BASE, SITUACAO, fmtDiferenca, fmtQtd, type Contagem, type Permissoes } from './_components/contagem';

interface Peca {
  variation_id: number;
  produto: string;
  grade: string | null;
  sku: string;
}

interface Contada extends Peca {
  qtd_contada: number;
  contado_por: string;
}

interface Diferenca extends Peca {
  saldo: number;
  contado: number;
  diferenca: number;
  valor: number | null;
}

interface Totais {
  itens: number;
  pecas: number;
  faltam: number;
}

interface Props {
  contagem: Contagem;
  contados: Contada[];
  totais: Totais;
  faltantes: Peca[];
  diferencas: Diferenca[] | null;
  recusa_aprovar: string | null;
  permissions: Permissoes;
  /** Só vem com a chave `inventario_rfid` ligada. */
  rfid?: boolean;
}

interface Leitura {
  codigo: string;
  quantidade: number;
  chave: string;
}

interface Lida {
  item: Contada;
  totais: Totais;
}

const nomeDe = (p: Peca) => (p.grade ? `${p.produto} · ${p.grade}` : p.produto);

const NomeDaPeca = ({ peca }: { peca: Peca }) => (
  <>
    <b className="font-semibold">{nomeDe(peca)}</b>
    <span className="block text-xs text-muted-foreground">{peca.sku}</span>
  </>
);

// ── Contando ───────────────────────────────────────────────────

function Contando({ contagem, contados, totais, faltantes, permissions, rfid }: Props) {
  const url = `${BASE}/${contagem.id}`;
  const [lista, setLista] = useState(contados);
  const [soma, setSoma] = useState(totais);
  const [codigo, setCodigo] = useState('');
  const [quantidade, setQuantidade] = useState('1');
  const [ultima, setUltima] = useState<{ texto: string; erro: boolean } | null>(null);
  const [semRede, setSemRede] = useState<Leitura[]>([]);
  const [ocupado, setOcupado] = useState(false);
  const [camera, setCamera] = useState(false);
  const campo = useRef<HTMLInputElement>(null);
  const fila = useRef<Promise<void>>(Promise.resolve());
  const { pedir, dialogo } = useConfirmarAcao();

  useEffect(() => setLista(contados), [contados]);
  useEffect(() => setSoma(totais), [totais]);

  const guardar = (r: Lida) => {
    setLista((a) => [r.item, ...a.filter((x) => x.variation_id !== r.item.variation_id)]);
    setSoma(r.totais);
  };

  // Uma leitura por vez, na ordem em que o leitor mandou. A que não chegou fica guardada com a mesma chave.
  const mandar = (l: Leitura) => {
    fila.current = fila.current.then(async () => {
      const r = await enviar<Lida>(`${url}/leituras`, 'POST', l);
      if (r.status === 0) {
        setSemRede((a) => [...a, l]);
        setUltima({ texto: `Sem rede: ${l.codigo} ficou guardado para reenviar.`, erro: true });
        return;
      }
      if (!r.ok || !r.dados) {
        setUltima({ texto: r.mensagem, erro: true });
        return;
      }
      guardar(r.dados);
      setUltima({ texto: `${nomeDe(r.dados.item)}: ${fmtQtd(r.dados.item.qtd_contada)}`, erro: false });
    });
  };

  const ler = (e: FormEvent) => {
    e.preventDefault();
    const c = codigo.trim();
    const q = lerNumero(quantidade);
    if (!c) return;
    if (q <= 0) {
      setUltima({ texto: 'A quantidade precisa ser maior que zero.', erro: true });
      return;
    }
    mandar({ codigo: c, quantidade: q, chave: novaChave() });
    setCodigo('');
    setQuantidade('1');
    campo.current?.focus();
  };

  const reenviar = () => {
    const guardadas = semRede;
    setSemRede([]);
    guardadas.forEach(mandar);
  };

  // Na mesma fila das leituras: a correção não atravessa uma leitura que ainda está indo.
  const corrigir = (item: Contada, valor: string) => {
    const q = lerNumero(valor);
    if (valor.trim() === '' || q === item.qtd_contada) return;
    fila.current = fila.current.then(() => gravarCorrecao(item, q));
  };

  const gravarCorrecao = async (item: Contada, q: number) => {
    const r = await enviar<Lida>(`${url}/itens/${item.variation_id}`, 'PUT', { quantidade: q });
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    const { item: novo, totais: t } = r.dados;
    setLista((a) => a.map((x) => (x.variation_id === novo.variation_id ? novo : x)));
    setSoma(t);
  };

  const agir = async (caminho: string, metodo: 'POST' | 'DELETE', feito: string) => {
    setOcupado(true);
    await fila.current;
    const r = await enviar(`${url}/${caminho}`, metodo);
    setOcupado(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(feito);
    router.reload();
  };

  const parado = ocupado || semRede.length > 0;
  return (
    <Stack gap={4}>
      <Grid min="sm" gap={4} data-contract="totais">
        <KpiCard label="Itens contados" value={fmtQtd(soma.itens)} description={contagem.setor} />
        <KpiCard label="Peças contadas" value={fmtQtd(soma.pecas)} />
        <KpiCard label="Faltam contar" value={fmtQtd(soma.faltam)} description="itens com saldo que ninguém leu" tone={soma.faltam > 0 ? 'warning' : 'success'} />
      </Grid>

      {permissions.contar && (
        <Card data-contract="leitor">
          <CardContent className="pt-6">
            <Inline asChild gap={3} align="end" wrap>
              <form onSubmit={ler}>
                <Stack gap={1} className="min-w-48 flex-1">
                  <Label htmlFor="leitor">Código da etiqueta</Label>
                  <Input id="leitor" ref={campo} autoFocus autoComplete="off" value={codigo} placeholder="Passe o leitor ou digite o código" onChange={(e) => setCodigo(e.target.value)} />
                </Stack>
                <Stack gap={1} className="w-24">
                  <Label htmlFor="leitor-qtd">Quantidade</Label>
                  <Input id="leitor-qtd" inputMode="decimal" className="text-right font-mono" value={quantidade} onChange={(e) => setQuantidade(e.target.value)} />
                </Stack>
                <Button type="submit">Somar</Button>
                <Button type="button" variant="outline" aria-pressed={camera} onClick={() => setCamera((a) => !a)}>
                  <Camera className="h-4 w-4" aria-hidden="true" />
                  {camera ? 'Fechar câmera' : 'Usar a câmera'}
                </Button>
              </form>
            </Inline>
            {camera && (
              <div className="mt-3 max-w-md">
                <LeitorDeCodigo onLer={(lido) => mandar({ codigo: lido, quantidade: 1, chave: novaChave() })} />
              </div>
            )}
            <p role="status" className={`mt-3 text-base font-medium ${ultima?.erro ? 'text-destructive' : 'text-foreground'}`}>
              {ultima?.texto ?? 'Cada leitura soma uma peça.'}
            </p>
            {semRede.length > 0 && (
              <Button type="button" variant="outline" size="sm" className="mt-2" onClick={reenviar}>
                Reenviar {semRede.length} {semRede.length === 1 ? 'leitura' : 'leituras'}
              </Button>
            )}
          </CardContent>
        </Card>
      )}

      {rfid && permissions.contar && <LeituraRfid url={url} onContou={() => router.reload()} />}

      <Grid gap={4} className="lg:grid-cols-2">
        <Card data-contract="contados">
          <CardHeader>
            <CardTitle className="text-sm">Contados</CardTitle>
            <CardDescription>Digitou errado? Corrija o número. Para contar a peça do zero, use a seta.</CardDescription>
          </CardHeader>
          <CardContent>
            {lista.length === 0 ? (
              <p className="text-sm text-muted-foreground">Nada contado ainda.</p>
            ) : (
              <table className="w-full text-sm">
                <caption className="sr-only">Peças contadas</caption>
                <tbody>
                  {lista.map((i) => (
                    <tr key={i.variation_id} className="border-b border-border last:border-0">
                      <td className="py-2 pr-2">
                        <NomeDaPeca peca={i} />
                      </td>
                      <td className="py-2 text-right">
                        <Input
                          key={i.qtd_contada}
                          className="ml-auto h-9 w-20 text-right font-mono"
                          inputMode="decimal"
                          aria-label={`Quantidade contada de ${nomeDe(i)}`}
                          defaultValue={fmtQtd(i.qtd_contada).replace(/\./g, '')}
                          disabled={!permissions.contar}
                          onBlur={(e) => corrigir(i, e.target.value)}
                          onKeyDown={(e) => {
                            if (e.key === 'Enter') e.currentTarget.blur();
                          }}
                        />
                      </td>
                      {permissions.contar && (
                        <td className="py-2 text-right">
                          <Button type="button" variant="ghost" size="icon" className="h-11 w-11" aria-label={`Contar ${nomeDe(i)} de novo`} title="Contar de novo"
                            onClick={() => void agir(`itens/${i.variation_id}`, 'DELETE', 'Peça fora da contagem. Leia de novo.')}>
                            <RotateCcw className="h-4 w-4" aria-hidden="true" />
                          </Button>
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
            {soma.itens > lista.length && <p className="mt-2 text-xs text-muted-foreground">Mostrando os {lista.length} últimos de {fmtQtd(soma.itens)}.</p>}
          </CardContent>
        </Card>

        <Card data-contract="faltantes">
          <CardHeader>
            <CardTitle className="text-sm">Faltam contar</CardTitle>
            <CardDescription>O sistema diz que estas peças estão na loja. Peça que fica nesta lista não é ajustada.</CardDescription>
          </CardHeader>
          <CardContent>
            {soma.faltam === 0 ? (
              <p className="text-sm text-muted-foreground">Tudo o que tem saldo foi contado.</p>
            ) : (
              <Stack gap={2}>
                {permissions.contar && (
                  <Button type="button" variant="outline" size="sm" disabled={parado} className="self-start"
                    onClick={() => pedir({
                      titulo: `Contar ${fmtQtd(soma.faltam)} ${soma.faltam === 1 ? 'item' : 'itens'} como zero?`,
                      descricao: 'Use só depois de contar o setor inteiro. Estas peças viram falta e, se a contagem for aprovada, saem do estoque.',
                      rotuloConfirmar: 'Contar como zero',
                      onConfirmar: () => void agir('zerar-faltantes', 'POST', 'Peças não encontradas contadas como zero.'),
                    })}>
                    Não estão na loja: contar como zero
                  </Button>
                )}
                <ul className="text-sm">
                  {faltantes.filter((f) => !lista.some((l) => l.variation_id === f.variation_id)).map((f) => (
                    <li key={f.variation_id} className="border-b border-border py-2 last:border-0">
                      <NomeDaPeca peca={f} />
                    </li>
                  ))}
                </ul>
                {soma.faltam > faltantes.length && <p className="text-xs text-muted-foreground">Mostrando {faltantes.length} de {fmtQtd(soma.faltam)}.</p>}
              </Stack>
            )}
          </CardContent>
        </Card>
      </Grid>

      <Inline gap={2} wrap justify="end" data-contract="acoes">
        <Button type="button" variant="ghost" disabled={ocupado}
          onClick={() => pedir({
            titulo: 'Cancelar esta contagem?',
            descricao: 'O que foi contado não vale mais. O estoque não muda.',
            rotuloConfirmar: 'Cancelar contagem',
            onConfirmar: () => void agir('cancelar', 'POST', 'Contagem cancelada. O estoque não mudou.'),
          })}>
          Cancelar contagem
        </Button>
        <Button type="button" disabled={parado || soma.itens === 0}
          onClick={() => pedir({
            titulo: 'Fechar a contagem?',
            descricao: soma.faltam > 0
              ? `${fmtQtd(soma.faltam)} ${soma.faltam === 1 ? 'item não foi contado e fica' : 'itens não foram contados e ficam'} como está no sistema. Depois de fechada, quem aprova confere as diferenças.`
              : 'Tudo contado. Quem aprova confere as diferenças antes de o estoque mudar.',
            rotuloConfirmar: 'Fechar contagem',
            onConfirmar: () => void agir('fechar', 'POST', 'Contagem fechada.'),
          })}>
          Fechar contagem
        </Button>
      </Inline>
      {dialogo}
    </Stack>
  );
}

// ── Diferenças ─────────────────────────────────────────────────

function Diferencas({ contagem, diferencas, recusa_aprovar, totais }: Props & { diferencas: Diferenca[] }) {
  const url = `${BASE}/${contagem.id}`;
  const [marcadas, setMarcadas] = useState<number[]>([]);
  const [ocupado, setOcupado] = useState(false);
  const { pedir, dialogo } = useConfirmarAcao();
  const fechada = contagem.status === 'fechada';
  const comValor = diferencas.some((d) => d.valor !== null);
  const soma = (f: (d: Diferenca) => boolean, campo: 'diferenca' | 'valor') =>
    Math.round(diferencas.filter(f).reduce((s, d) => s + (d[campo] ?? 0), 0) * 10000) / 10000;
  const falta = (d: Diferenca) => d.diferenca < 0;
  const sobra = (d: Diferenca) => d.diferenca > 0;

  const agir = async (caminho: string, feito: string, corpo?: unknown) => {
    setOcupado(true);
    const r = await enviar(`${url}/${caminho}`, 'POST', corpo);
    setOcupado(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(feito);
    setMarcadas([]);
    router.reload();
  };

  return (
    <Stack gap={4}>
      <Grid min="sm" gap={4} data-contract="resumo-diferencas">
        <KpiCard label="Itens contados" value={fmtQtd(totais.itens)} description={`${fmtQtd(diferencas.length)} com diferença`} />
        <KpiCard label="Falta" value={`${fmtQtd(Math.abs(soma(falta, 'diferenca')))} un`} description={comValor ? fmtBRL(Math.abs(soma(falta, 'valor'))) : undefined} tone={diferencas.some(falta) ? 'danger' : 'default'} />
        <KpiCard label="Sobra" value={`${fmtQtd(soma(sobra, 'diferenca'))} un`} description={comValor ? fmtBRL(soma(sobra, 'valor')) : undefined} tone={diferencas.some(sobra) ? 'info' : 'default'} />
      </Grid>

      <Card data-contract="diferencas">
        <CardHeader>
          <CardTitle className="text-sm">Diferenças</CardTitle>
          <CardDescription>
            {fechada
              ? 'O ajuste soma ou tira só a diferença do saldo de agora: o que vendeu depois da contagem não é cobrado de novo.'
              : 'O que foi ajustado no estoque.'}
          </CardDescription>
        </CardHeader>
        <CardContent className="overflow-x-auto">
          {diferencas.length === 0 ? (
            <p className="text-sm text-muted-foreground">Tudo bateu. Nenhuma diferença.</p>
          ) : (
            <table className="w-full text-sm">
              <caption className="sr-only">Diferenças da contagem</caption>
              <thead>
                <tr className="border-b border-border text-xs text-muted-foreground">
                  {fechada && <th scope="col" className="py-2 pr-2 text-left font-medium"><span className="sr-only">Contar de novo</span></th>}
                  <th scope="col" className="py-2 text-left font-medium">Peça</th>
                  <th scope="col" className="py-2 pl-3 text-right font-medium">Sistema</th>
                  <th scope="col" className="py-2 pl-3 text-right font-medium">Contado</th>
                  <th scope="col" className="py-2 pl-3 text-right font-medium">Diferença</th>
                  {comValor && <th scope="col" className="py-2 pl-3 text-right font-medium">Custo</th>}
                </tr>
              </thead>
              <tbody>
                {diferencas.map((d) => (
                  <tr key={d.variation_id} className="border-b border-border last:border-0">
                    {fechada && (
                      <td className="py-2 pr-2">
                        <Checkbox
                          aria-label={`Contar ${nomeDe(d)} de novo`}
                          checked={marcadas.includes(d.variation_id)}
                          onCheckedChange={(v) => setMarcadas((a) => (v === true ? [...a, d.variation_id] : a.filter((x) => x !== d.variation_id)))}
                        />
                      </td>
                    )}
                    <td className="py-2 pr-2"><NomeDaPeca peca={d} /></td>
                    <td className="py-2 pl-3 text-right font-mono">{fmtQtd(d.saldo)}</td>
                    <td className="py-2 pl-3 text-right font-mono">{fmtQtd(d.contado)}</td>
                    <td className={`py-2 pl-3 text-right font-mono font-semibold ${d.diferenca < 0 ? 'text-destructive' : 'text-info'}`}>{fmtDiferenca(d.diferenca)}</td>
                    {comValor && <td className="whitespace-nowrap py-2 pl-3 text-right font-mono">{d.valor === null ? '—' : fmtBRL(d.valor).replace('-', '−')}</td>}
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </CardContent>
      </Card>

      {fechada && (
        <Stack gap={2} data-contract="acoes">
          {recusa_aprovar && <p role="note" className="text-sm text-warning-fg">{recusa_aprovar}</p>}
          <Inline gap={2} wrap justify="end">
            <Button type="button" variant="ghost" disabled={ocupado}
              onClick={() => pedir({
                titulo: 'Cancelar esta contagem?',
                descricao: 'O estoque não muda.',
                rotuloConfirmar: 'Cancelar contagem',
                onConfirmar: () => void agir('cancelar', 'Contagem cancelada. O estoque não mudou.'),
              })}>
              Cancelar contagem
            </Button>
            <Button type="button" variant="outline" disabled={ocupado} onClick={() => void agir('reabrir', 'A contagem voltou a contar.', { variacoes: marcadas })}>
              {marcadas.length > 0 ? `Mandar contar de novo (${marcadas.length})` : 'Voltar a contar'}
            </Button>
            <Button type="button" disabled={ocupado || recusa_aprovar !== null}
              onClick={() => pedir({
                titulo: diferencas.length === 0 ? 'Aprovar sem diferença?' : 'Ajustar o estoque?',
                descricao: diferencas.length === 0
                  ? 'A contagem fica registrada como conferida. O estoque não muda.'
                  : `${fmtQtd(diferencas.length)} ${diferencas.length === 1 ? 'item muda' : 'itens mudam'} de saldo na loja ${contagem.loja}.`,
                rotuloConfirmar: 'Aprovar',
                onConfirmar: () => void agir('aprovar', 'Contagem aprovada.'),
              })}>
              Aprovar e ajustar o estoque
            </Button>
          </Inline>
        </Stack>
      )}
      {dialogo}
    </Stack>
  );
}

// ── Tela ───────────────────────────────────────────────────────

export default function ContagemShow(props: Props) {
  const { contagem, diferencas } = props;
  const s = SITUACAO[contagem.status];

  return (
    <>
      <Head title={`Contagem #${contagem.id}`} />
      <div data-contract="cabecalho">
        <PageHeader
          title={`Contagem #${contagem.id}`}
          subtitle={[contagem.loja, contagem.setor, contagem.descricao].filter(Boolean).join(' · ')}
          actions={
            <Inline gap={2} align="center">
              <Badge variant={s.tom} dot>{s.rotulo}</Badge>
              <Button asChild variant="outline">
                <Link href={BASE}>Todas as contagens</Link>
              </Button>
            </Inline>
          }
        />
      </div>
      <div className="mt-4 px-6 pb-6">
        {contagem.status === 'aberta' && <Contando {...props} />}
        {contagem.status !== 'aberta' && diferencas !== null && <Diferencas {...props} diferencas={diferencas} />}
        {contagem.status !== 'aberta' && diferencas === null && (
          <p className="text-sm text-muted-foreground">
            {contagem.status === 'fechada' && 'Contagem fechada. Agora é com quem aprova: o estoque ainda não mudou.'}
            {contagem.status === 'ajustada' && 'Contagem aprovada e estoque ajustado.'}
            {contagem.status === 'cancelada' && 'Contagem cancelada. O estoque não mudou.'}
          </p>
        )}
      </div>
    </>
  );
}

ContagemShow.layout = (page: ReactNode) => {
  const { contagem } = dadosDaTela<Props>(page);
  return (
    <AppShellV2 title={`Contagem #${contagem.id}`} breadcrumbItems={[{ label: 'Estoque' }, { label: 'Contagem', href: BASE }, { label: `#${contagem.id}` }]}>
      {page}
    </AppShellV2>
  );
};
