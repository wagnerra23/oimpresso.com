// Loja/FotoDaPeca — Arrumar a foto da peça (/loja/foto-da-peca). Chave `foto_da_peca` (UC-VLOJ-579 a 581).
// Recorte, clareza e fundo branco feitos no aparelho da pessoa: nenhuma foto vai para serviço de fora. Ela compara e aprova.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import BuscaDePeca from '../_shared/BuscaDePeca';
import { primeiroErro } from '../_shared/texto';
import { clarear, fundoBranco, retangulo, type Fundo, type Proporcao } from './_components/foto';

export interface FotoDaPecaProps { peca: { id: number; nome: string; foto: string | null; original: string | null } | null }
const LADO = 1600;
const PROPORCOES: [Proporcao, string][] = [['original', 'Como está'], ['quadrada', 'Quadrada'], ['retrato', 'Em pé (4 por 5)']];
const INICIO = { proporcao: 'original' as Proporcao, zoom: 100, x: 50, y: 50, automatica: true, clareza: 0, branco: false, forca: 35 };

function Regua({ id, rotulo, valor, min, max, onChange }: { id: string; rotulo: string; valor: number; min: number; max: number; onChange: (n: number) => void }) {
  return <Stack gap={1} align="stretch"><Label htmlFor={id}>{rotulo}</Label><input id={id} type="range" className="w-full accent-primary" min={min} max={max} value={valor} onChange={(e) => onChange(Number(e.target.value))} /></Stack>;
}

export default function FotoDaPeca({ peca }: FotoDaPecaProps) {
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [imagem, setImagem] = useState<HTMLImageElement | null>(null);
  const [a, setA] = useState(INICIO);
  const [fundo, setFundo] = useState<Fundo | null>(null);
  const [aviso, setAviso] = useState<{ texto: string; erro: boolean } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const tela = useRef<HTMLCanvasElement>(null);
  const mudar = (m: Partial<typeof INICIO>) => setA((v) => ({ ...v, ...m }));

  // A foto do cadastro, ou a que a pessoa escolheu do aparelho.
  useEffect(() => {
    setImagem(null); setFundo(null);
    const url = arquivo ? URL.createObjectURL(arquivo) : peca?.foto;
    if (!url) return undefined;
    const i = new Image();
    i.onload = () => setImagem(i);
    i.onerror = () => setAviso({ texto: 'Não deu para abrir esta foto. Escolha outra, em JPG, PNG ou WebP.', erro: true });
    i.src = url;
    return () => { i.onload = null; i.onerror = null; if (arquivo) URL.revokeObjectURL(url); };
  }, [arquivo, peca?.foto]);

  useEffect(() => {
    if (!imagem || !tela.current) return undefined;
    const t = window.setTimeout(() => {
      const c = tela.current;
      const ctx = c?.getContext('2d', { willReadFrequently: true });
      if (!c || !ctx) return;
      const r = retangulo(imagem.naturalWidth, imagem.naturalHeight, { proporcao: a.proporcao, zoom: a.zoom / 100, x: a.x, y: a.y });
      const escala = Math.min(1, LADO / Math.max(r.w, r.h));
      c.width = Math.round(r.w * escala); c.height = Math.round(r.h * escala);
      ctx.drawImage(imagem, r.x, r.y, r.w, r.h, 0, 0, c.width, c.height);
      const px = ctx.getImageData(0, 0, c.width, c.height);
      // O fundo sai antes de clarear: a cor da borda ainda é a da foto.
      setFundo(a.branco ? fundoBranco(px.data, c.width, c.height, a.forca) : null);
      if (a.automatica || a.clareza !== 0) clarear(px.data, a.clareza, a.automatica);
      ctx.putImageData(px, 0, 0);
    }, 120);
    return () => window.clearTimeout(t);
  }, [imagem, a]);

  async function aprovar() {
    if (!peca || !tela.current) return;
    setOcupado(true); setAviso(null);
    const foto = await new Promise<Blob | null>((ok) => { tela.current?.toBlob(ok, 'image/jpeg', 0.9); });
    if (!foto) { setOcupado(false); setAviso({ texto: 'O navegador não conseguiu gerar a foto. Tente de novo.', erro: true }); return; }
    const f = new FormData();
    f.append('foto', new File([foto], 'peca.jpg', { type: 'image/jpeg' }));
    if (arquivo) f.append('original', arquivo);
    await mandar(`/loja/foto-da-peca/${peca.id}`, f, 'Foto trocada no cadastro. A original ficou guardada.');
  }
  async function mandar(url: string, corpo: FormData | Record<string, unknown>, ok: string) {
    setOcupado(true);
    const r = await enviarJson(url, corpo);
    setOcupado(false);
    setAviso(r.ok ? { texto: ok, erro: false } : { texto: primeiroErro(r.erros), erro: true });
    if (r.ok) { setArquivo(null); setA(INICIO); router.reload(); }
  }

  return (
    <>
      <Head title="Arrumar foto da peça" />
      <PageHeader title="Arrumar foto da peça" subtitle="Recorte, clareie e deixe o fundo branco. A foto não sai do seu aparelho até você aprovar." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Card><CardContent className="py-4"><Stack gap={3} align="stretch">
          <BuscaDePeca url="/loja/foto-da-peca/pecas" rotulo="Peça" escolhida={peca?.nome ?? null} onEscolher={(p) => { setArquivo(null); setA(INICIO); setAviso(null); router.get('/loja/foto-da-peca', p ? { peca: p.product_id } : {}); }} />
          {peca && <Stack gap={1} align="start"><Label htmlFor="foto-arq">{peca.foto ? 'Usar outra foto do aparelho' : 'Esta peça não tem foto. Escolha uma do aparelho'}</Label><Input id="foto-arq" type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => { setAviso(null); setArquivo(e.target.files?.[0] ?? null); }} /></Stack>}
          {peca?.original && !arquivo && <Button variant="outline" size="sm" className="self-start" disabled={ocupado} onClick={() => void mandar(`/loja/foto-da-peca/${peca.id}/voltar`, {}, 'A foto original voltou para o cadastro.')}>Voltar à foto original</Button>}
          {aviso && <p role={aviso.erro ? 'alert' : 'status'} className={`text-sm ${aviso.erro ? 'text-destructive' : ''}`}>{aviso.texto}</p>}
        </Stack></CardContent></Card>
        {peca && imagem && (
          <Card><CardContent className="py-4"><Stack gap={4} align="stretch">
            <Grid fit="sm" gap={4}>
              <Stack gap={1} align="stretch"><p className="text-sm font-medium">Como está</p><img src={imagem.src} alt={`Foto atual de ${peca.nome}`} className="max-h-96 w-full rounded-md border border-border object-contain" /></Stack>
              <Stack gap={1} align="stretch"><p className="text-sm font-medium">Como vai ficar</p><canvas ref={tela} role="img" aria-label={`Foto arrumada de ${peca.nome}`} className="max-h-96 w-full rounded-md border border-border object-contain" /></Stack>
            </Grid>
            {fundo?.aviso && <p role="alert" className="text-sm text-destructive">{fundo.aviso}</p>}
            <Inline asChild gap={2} wrap><div role="group" aria-label="Formato">{PROPORCOES.map(([k, nome]) => <Button key={k} type="button" size="sm" variant={a.proporcao === k ? 'default' : 'outline'} aria-pressed={a.proporcao === k} onClick={() => mudar({ proporcao: k })}>{nome}</Button>)}</div></Inline>
            <Grid fit="sm" gap={3}>
              <Regua id="foto-zoom" rotulo="Aproximar" valor={a.zoom} min={100} max={400} onChange={(zoom) => mudar({ zoom })} />
              <Regua id="foto-x" rotulo="Para os lados" valor={a.x} min={0} max={100} onChange={(x) => mudar({ x })} />
              <Regua id="foto-y" rotulo="Para cima e para baixo" valor={a.y} min={0} max={100} onChange={(y) => mudar({ y })} />
              <Regua id="foto-luz" rotulo="Mais clara ou mais escura" valor={a.clareza} min={-50} max={50} onChange={(clareza) => mudar({ clareza })} />
            </Grid>
            <Inline gap={4} wrap>
              <Inline gap={2}><Checkbox id="foto-auto" checked={a.automatica} onCheckedChange={(v) => mudar({ automatica: v === true })} /><Label htmlFor="foto-auto">Acertar a luz sozinha</Label></Inline>
              <Inline gap={2}><Checkbox id="foto-branco" checked={a.branco} onCheckedChange={(v) => mudar({ branco: v === true })} /><Label htmlFor="foto-branco">Fundo branco</Label></Inline>
            </Inline>
            {a.branco && <><Regua id="foto-forca" rotulo="Força do fundo branco" valor={a.forca} min={5} max={100} onChange={(forca) => mudar({ forca })} /><p className="text-xs text-muted-foreground">Funciona em parede, lençol ou papel de uma cor só, com a peça de outra cor. Em piso, cabide ou manequim não fica bom.</p></>}
            <Inline gap={2} wrap><Button disabled={ocupado} onClick={() => void aprovar()}>Aprovar e usar esta foto</Button><Button variant="ghost" onClick={() => setA(INICIO)}>Desfazer os ajustes</Button></Inline>
          </Stack></CardContent></Card>
        )}
      </Stack>
    </>
  );
}

FotoDaPeca.layout = (page: ReactNode) => <AppShellV2 title="Arrumar foto da peça" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Arrumar foto da peça' }]}>{page}</AppShellV2>;
