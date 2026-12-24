/**
 * Pages/ComunicacaoVisual/Instalacao — o instalador no celular, na obra (US-COMVIS-007 · UC-PCV-25).
 *
 * Âncora de design: a tela "Instalação" do celular em prototipo-ui/cowork/Wagner/producao-cv-campo.jsx
 * (OS · dia e hora, cliente, endereço com "Abrir no mapa", checklist com foto antes, foto depois e assinatura).
 * Envia as duas fotos, colhe a assinatura do cliente (com o nome e o aceite de guardá-la) e conclui a
 * instalação. Concluir só fica ativo quando o comprovante tem os três itens. Concluída, a tela oferece o
 * protocolo em PDF (GET /comunicacao-visual/instalacoes/{id}/protocolo, ProtocoloInstalacao).
 *
 * A tela não decide o que pode: manda tudo pela API do comprovante
 * (POST /comunicacao-visual/api/instalacoes/{id}/fotos|assinatura|concluir) e, quando ela recusa
 * (instalação concluída, arquivo que não é imagem, assinatura já colhida, item faltando), mostra a
 * mensagem dela no alerta "Não enviado".
 *
 * Persona: instalador da gráfica, no celular, em pé na frente da fachada. Tokens DS v4, sem cor crua.
 *
 * @see resources/js/Pages/ComunicacaoVisual/Instalacao.charter.md
 * @see resources/js/Pages/ComunicacaoVisual/Instalacao.casos.md
 * @see Modules/ComunicacaoVisual/Http/Controllers/InstalacaoCampoController.php
 */
import { useCallback, useMemo, useState, type ChangeEvent, type ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
import { Camera, Check, FileText, MapPin, Phone } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { QuadroAssinatura } from '@/Components/shared/QuadroAssinatura';
import { Inline, Stack } from '@/Components/layout';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { comPrefixo } from './_components/rotulos';
import { AvisoDaFila } from './_components/campo';
import { ate3Casas, depositoDoNavegador, useFila, type CorpoDaFila } from './_lib/campo';
import { CompararFoto } from './_components/LeiturasComIa';
import { NoLocal, type CampoProps } from './_components/NoLocal';

export interface InstalacaoCampo {
  id: number;
  /** UC-CVOSF-06: OS desta empresa ligada à instalação, para abrir a ficha dela; null = sem OS. */
  os_id?: number | null;
  os_numero: string | null;
  cliente: string | null;
  /** UC-CVCEL-11: celular do cadastro, para ligar do local. */
  telefone?: string | null;
  endereco: string | null;
  inicio: string | null; // ISO com o offset do servidor
  fim: string | null;
  equipe: string[];
  veiculo: string | null;
  status: string;
}

export interface Comprovante {
  foto_antes: boolean;
  foto_depois: boolean;
  assinatura: { assinado_por: string | null; em: string } | null;
  status: string;
  pode_concluir: boolean;
}

export interface ServicoDaInstalacao {
  observacoes: string | null;
  itens: { descricao: string; material: string | null; largura_m: number; altura_m: number; quantidade: number; observacoes: string | null }[];
  arquivos: { id: number; nome: string; url: string }[];
}

interface Props {
  instalacao: InstalacaoCampo;
  comprovante: Comprovante;
  podeRegistrar: boolean;
  /** UC-CVCEL-13: o que será instalado, sem preço. */
  servico?: ServicoDaInstalacao;
  /** Só quem abre a ficha da OS vê o atalho para ela. */
  podeVerOs?: boolean;
  /** US-COMVIS-078: comparar a foto com a arte, para quem coordena, com a função ligada. */
  ia?: boolean;
  /** US-COMVIS-064 e 065: nulo com as funções de rua desligadas. */
  campo?: CampoProps | null;
}

type TipoFoto = 'foto_antes' | 'foto_depois';

const ESTADO: Record<string, [string, 'info' | 'warning' | 'success' | 'neutral']> = {
  agendada: ['Agendada', 'info'],
  em_execucao: ['Em execução', 'warning'],
  aguardando_reagendamento: ['A reagendar', 'warning'],
  concluida: ['Concluída', 'success'],
  cancelada: ['Cancelada', 'neutral'],
};

// Data e hora saem do texto ISO do servidor, sem conversão para o fuso do navegador (mesma regra da Agenda).
const ddmm = (iso: string) => `${iso.slice(8, 10)}/${iso.slice(5, 7)}`;
const hora = (iso: string) => iso.slice(11, 16);

function csrf(): string {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

export default function Instalacao({ instalacao, comprovante, podeRegistrar, campo = null, ia = false, servico, podeVerOs = true }: Props) {
  const deposito = useMemo(() => depositoDoNavegador(), []);
  const recarregarComprovante = useCallback(() => router.reload({ only: ['comprovante'] }), []);
  const fila = useFila(deposito, recarregarComprovante);
  const [enviando, setEnviando] = useState<string | null>(null);
  const [png, setPng] = useState<string | null>(null);
  const [assinadoPor, setAssinadoPor] = useState('');
  const [aceite, setAceite] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const fechada = comprovante.status === 'concluida' || comprovante.status === 'cancelada';
  const [rotulo, tom] = ESTADO[instalacao.status] ?? [instalacao.status, 'neutral'];
  const quando = instalacao.inicio
    ? `${ddmm(instalacao.inicio)} às ${hora(instalacao.inicio)}${instalacao.fim ? `–${hora(instalacao.fim)}` : ''}`
    : 'Sem horário';

  /** POST na API do comprovante. Sucesso recarrega só as props pedidas; recusa vira o alerta "Não enviado". */
  async function postar(acao: string, caminho: string, corpo: FormData | Record<string, unknown>, sucesso: number, recarregar: string[]) {
    setEnviando(acao);
    setErro(null);
    const json = !(corpo instanceof FormData);
    try {
      const res = await fetch(`/comunicacao-visual/api/instalacoes/${instalacao.id}/${caminho}`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrf(),
          'X-Requested-With': 'XMLHttpRequest',
          ...(json ? { 'Content-Type': 'application/json' } : {}),
        },
        body: json ? JSON.stringify(corpo) : corpo,
      });
      if (res.status === sucesso) {
        router.reload({ only: recarregar });
        return true;
      }
      const resposta = await res.json().catch(() => ({}));
      setErro(res.status === 401 || res.status === 419 ? 'Sua sessão venceu. Entre de novo para concluir.' : (resposta?.message ?? `Não foi enviado (HTTP ${res.status}).`));
    } catch {
      setErro('Sem conexão: nada foi enviado. Tente de novo.');
    } finally {
      setEnviando(null);
    }
    return false;
  }

  function enviarFoto(tipo: TipoFoto, e: ChangeEvent<HTMLInputElement>) {
    const arquivo = e.target.files?.[0];
    e.target.value = '';
    if (!arquivo) return;
    void subir(tipo, 'fotos', [['tipo', tipo], ['arquivo', arquivo]], tipo === 'foto_antes' ? 'foto antes' : 'foto depois');
  }

  /** Foto e assinatura não se perdem sem internet: ficam no aparelho e sobem depois (UC-CVCEL-12). */
  async function subir(acao: string, caminho: string, corpo: CorpoDaFila, oQue: string) {
    setEnviando(acao);
    setErro(null);
    try {
      await fila.enviar(`/comunicacao-visual/api/instalacoes/${instalacao.id}/${caminho}`, corpo, oQue);
      return true;
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não foi enviado.');
      return false;
    } finally {
      setEnviando(null);
    }
  }

  async function salvarAssinatura() {
    if (!png) return;
    if (await subir('assinatura', 'assinatura', { png, assinado_por: assinadoPor.trim(), consentimento: aceite }, 'assinatura')) {
      setPng(null);
      setAssinadoPor('');
      setAceite(false);
    }
  }

  const fotos: { tipo: TipoFoto; nome: string; feito: boolean }[] = [
    { tipo: 'foto_antes', nome: 'Foto antes', feito: comprovante.foto_antes },
    { tipo: 'foto_depois', nome: 'Foto depois', feito: comprovante.foto_depois },
  ];

  return (
    <>
      <Head title={`Instalação ${instalacao.os_numero ?? `#${instalacao.id}`}`} />

      <div data-contract="cabecalho">
        <PageHeader title="Instalação" subtitle={instalacao.os_numero ? comPrefixo(instalacao.os_numero) : undefined} below={<ModuleTabs modulo="Comunicação Visual" active="agenda" />} />
      </div>

      <div className="mx-auto w-full max-w-md space-y-4 p-4">
        <Card data-contract="instalacao">
          <CardContent className="pt-4">
            <Stack gap={1}>
              <Inline gap={2} justify="between">
                <span className="text-xs text-muted-foreground">{quando}</span>
                <Badge variant={tom}>{rotulo}</Badge>
              </Inline>
              <b className="text-base">{instalacao.cliente ?? 'Cliente não informado'}</b>
              {instalacao.endereco ? (
                <>
                  <span className="text-sm text-muted-foreground">{instalacao.endereco}</span>
                  <a
                    className="inline-flex items-center gap-1 text-sm text-primary underline-offset-2 hover:underline"
                    href={`https://maps.google.com/?q=${encodeURIComponent(instalacao.endereco)}`}
                    target="_blank"
                    rel="noreferrer"
                  >
                    <MapPin size={14} aria-hidden /> Abrir no mapa
                  </a>
                </>
              ) : (
                <span className="text-sm text-muted-foreground">Endereço não cadastrado no cliente.</span>
              )}
              {instalacao.telefone && (
                <a className="inline-flex items-center gap-1 text-sm text-primary underline-offset-2 hover:underline" href={`tel:${instalacao.telefone.replace(/[^\d+]/g, '')}`}>
                  <Phone size={14} aria-hidden /> Ligar para {instalacao.telefone}
                </a>
              )}
              <span className="text-xs text-muted-foreground">
                {[instalacao.equipe.join(' + '), instalacao.veiculo].filter(Boolean).join(' · ')}
              </span>
              {instalacao.os_id && podeVerOs ? (
                <a
                  className="text-sm text-primary underline-offset-2 hover:underline"
                  href={`/comunicacao-visual/ordens/${instalacao.os_id}`}
                  data-contract="ver-os"
                >
                  Ver a OS: peças, medidas e arte
                </a>
              ) : null}
            </Stack>
          </CardContent>
        </Card>

        {servico && (servico.itens.length > 0 || servico.arquivos.length > 0 || servico.observacoes) && <OQueInstalar servico={servico} />}
        <AvisoDaFila esperando={fila.esperando} recusa={fila.recusa} sessaoVenceu={fila.sessaoVenceu} onMandar={() => void fila.esvaziar()} />
        {ia && comprovante.foto_depois && <CompararFoto instalacaoId={instalacao.id} />}
        {campo && <NoLocal id={instalacao.id} campo={campo} pode={podeRegistrar && !fechada} />}

        <Card data-contract="checklist">
          <CardHeader>
            <CardTitle>Comprovante</CardTitle>
          </CardHeader>
          <CardContent>
            <ul className="divide-y divide-border" aria-label="Comprovante da instalação">
              {fotos.map((f) => (
                <Inline asChild key={f.tipo} gap={3} justify="between">
                  <li data-item={f.tipo} className="min-h-12 py-2">
                  <Inline gap={2}>
                    <Marca feito={f.feito} />
                    <span>{f.nome}</span>
                  </Inline>
                  {podeRegistrar && !fechada ? (
                    <label className="inline-flex h-10 cursor-pointer items-center gap-1.5 rounded-md border border-border px-3 text-sm has-[:disabled]:opacity-50">
                      <Camera size={15} aria-hidden />
                      {enviando === f.tipo ? 'Enviando…' : f.feito ? 'Refazer foto' : 'Tirar foto'}
                      <input
                        type="file"
                        accept="image/*"
                        capture="environment"
                        className="sr-only"
                        aria-label={`${f.feito ? 'Refazer' : 'Tirar'} ${f.nome.toLowerCase()}`}
                        disabled={enviando !== null}
                        onChange={(e) => enviarFoto(f.tipo, e)}
                      />
                    </label>
                  ) : (
                    <span className="text-sm text-muted-foreground">{f.feito ? 'Enviada' : 'Pendente'}</span>
                  )}
                  </li>
                </Inline>
              ))}
              <Inline asChild gap={3} justify="between">
                <li data-item="assinatura" className="min-h-12 py-2">
                <Inline gap={2}>
                  <Marca feito={comprovante.assinatura !== null} />
                  <span>Assinatura do cliente</span>
                </Inline>
                <span className="text-sm text-muted-foreground">
                  {comprovante.assinatura ? `Assinado por ${comprovante.assinatura.assinado_por ?? 'cliente'}` : 'Pendente'}
                </span>
                </li>
              </Inline>
            </ul>
            {podeRegistrar && !fechada && comprovante.assinatura === null && (
              <Stack gap={2} data-contract="assinatura" className="mt-3">
                <QuadroAssinatura onChange={setPng} disabled={enviando !== null} rotulo="Quadro de assinatura do cliente" />
                <Stack gap={1}>
                  <Label htmlFor="cv-assinado-por">Nome de quem assinou</Label>
                  <Input
                    id="cv-assinado-por"
                    value={assinadoPor}
                    maxLength={120}
                    onChange={(e) => setAssinadoPor(e.target.value)}
                  />
                </Stack>
                <Inline gap={2} align="start">
                  <Checkbox id="cv-aceite" checked={aceite} onCheckedChange={(v) => setAceite(v === true)} />
                  <Label htmlFor="cv-aceite" className="text-sm font-normal leading-snug">
                    O cliente concorda que esta assinatura fique guardada como comprovante da instalação.
                  </Label>
                </Inline>
                <Button
                  type="button"
                  variant="outline"
                  disabled={!png || assinadoPor.trim() === '' || !aceite || enviando !== null}
                  onClick={salvarAssinatura}
                >
                  {enviando === 'assinatura' ? 'Salvando…' : 'Salvar assinatura'}
                </Button>
              </Stack>
            )}
          </CardContent>
        </Card>

        {podeRegistrar && !fechada && (
          <Stack gap={1} data-contract="concluir">
            <Button
              type="button"
              className="h-11 w-full"
              disabled={!comprovante.pode_concluir || enviando !== null}
              onClick={() => postar('concluir', 'concluir', {}, 200, ['comprovante', 'instalacao'])}
            >
              {enviando === 'concluir' ? 'Concluindo…' : 'Concluir instalação'}
            </Button>
            {!comprovante.pode_concluir && (
              <span className="text-xs text-muted-foreground">Libera com foto antes, foto depois e assinatura do cliente.</span>
            )}
          </Stack>
        )}
        {comprovante.status === 'concluida' && (
          <Alert data-contract="concluida">
            <AlertTitle>Instalação concluída</AlertTitle>
            <AlertDescription>
              <Stack gap={2}>
                <span>O comprovante está completo e não recebe mais fotos nem assinatura.</span>
                <Button asChild variant="outline" className="w-full">
                  <a href={`/comunicacao-visual/instalacoes/${instalacao.id}/protocolo`} target="_blank" rel="noreferrer">
                    <FileText size={15} aria-hidden /> Baixar protocolo (PDF)
                  </a>
                </Button>
              </Stack>
            </AlertDescription>
          </Alert>
        )}

        {erro && (
          <Alert variant="destructive" data-contract="erro">
            <AlertTitle>Não enviado</AlertTitle>
            <AlertDescription>{erro}</AlertDescription>
          </Alert>
        )}
        {!podeRegistrar && !fechada && (
          <p className="text-sm text-muted-foreground">Você pode ver esta instalação, mas não registrar o comprovante.</p>
        )}
      </div>
    </>
  );
}

/** Peças, medidas e arte para quem está no local (UC-CVCEL-13). Preço não vem do servidor. */
export function OQueInstalar({ servico }: { servico: ServicoDaInstalacao }) {
  return (
    <Card data-contract="servico">
      <CardHeader><CardTitle>O que instalar</CardTitle></CardHeader>
      <CardContent>
        <Stack gap={3}>
          {servico.observacoes && <p className="text-sm">{servico.observacoes}</p>}
          {servico.itens.length > 0 && (
            <ul className="divide-y divide-border text-sm" aria-label="Peças">
              {servico.itens.map((i, n) => (
                <li key={n} className="py-2">
                  <span className="font-medium">{i.quantidade} × {i.descricao}</span>
                  <span className="block text-muted-foreground">{[`${ate3Casas(i.largura_m)} × ${ate3Casas(i.altura_m)} m`, i.material, i.observacoes].filter(Boolean).join(' · ')}</span>
                </li>
              ))}
            </ul>
          )}
          {servico.arquivos.length > 0 && (
            <ul className="space-y-1 text-sm" aria-label="Arte e fotos">
              {servico.arquivos.map((a) => (
                <li key={a.id}>
                  <a className="inline-flex min-h-9 items-center gap-1 text-primary underline-offset-2 hover:underline" href={a.url} target="_blank" rel="noreferrer"><FileText size={14} aria-hidden /> {a.nome}</a>
                </li>
              ))}
            </ul>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}

function Marca({ feito }: { feito: boolean }) {
  return (
    <span
      aria-hidden
      className={`inline-flex size-5 items-center justify-center rounded-full border ${feito ? 'border-primary bg-primary text-primary-foreground' : 'border-border'}`}
    >
      {feito ? <Check size={13} /> : null}
    </span>
  );
}

Instalacao.layout = (page: ReactNode) => (
  <AppShellV2
    title="Comunicação Visual"
    breadcrumbItems={[
      { label: 'Comunicação Visual', href: '/comunicacao-visual' },
      { label: 'Agenda de instalação', href: '/comunicacao-visual/agenda' },
      { label: 'Instalação' },
    ]}
  >
    {page}
  </AppShellV2>
);
