// @memcofre
//   tela: /fisio/fiscal
//   module: Fisio
//   stories: US-FISIO-023 (UC-FFI-01..07) · US-FISIO-024 (UC-FFI-08)
//   permissao: fisio.access · marcar recibo e baixar o lote do Receita Saúde exigem fisio.editar
//
// Documentos fiscais do dia (fonte: prototipo-ui/cowork/Wagner/prototipos/fisio/FiscalFila.dc.html).
// Aba CNPJ: NFS-e lidas do módulo NFSe. Aba CPF: fila do Receita Saúde sobre os pagamentos do
// núcleo; o Fisio só marca o envio. O lote do dia sai no CSV do Manual do Receita Saúde v2.1,
// pergunta 24 (US-FISIO-024), para importar no e-CAC › Carnê-Leão › Escrituração.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, Link, usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import FisioAreaHeader from '../_components/FisioAreaHeader';
import SubNav from '@/Components/shared/SubNav';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { FieldError } from '@/Components/ui/field-state';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';

interface Nota { id: number; numero: string | null; status: string; tomador: string; erro: string | null }
interface Recibo { payment_id: number | null; baixa_id: number | null; patient_id: number; pagador: string; valor: string; cpf_ok: boolean; cpf_fim: string | null; status: string; numero: string | null }
interface Lote { tem_cpf: boolean; cpf_fim: string | null; ocupacao: string; registro: string | null }
interface Props { dia: string; pode_editar: boolean; so_parte?: boolean; notas?: Nota[]; recibos?: Recibo[]; nfse_fisioterapia?: { estado: 'sem_nfse' | 'pendente' | 'pronta' }; lote?: Lote }

const isoLocal = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const somarDias = (dia: string, n: number) => { const d = new Date(`${dia}T12:00:00`); d.setDate(d.getDate() + n); return isoLocal(d); };
const CHAVE_ABA = 'fisio.fiscal.aba';
const abaGuardada = (): 'pj' | 'pf' => {
  try { return typeof window !== 'undefined' && window.localStorage.getItem(CHAVE_ABA) === 'pf' ? 'pf' : 'pj'; } catch { return 'pj'; }
};

const moeda = (v: string) => Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const ROTULO_NOTA: Record<string, string> = { emitida: 'autorizada', erro: 'rejeitada', processando: 'enviando', rascunho: 'rascunho', cancelada: 'cancelada' };

// Recebido na venda ou na tela do Financeiro: cada um tem a sua marca.
const urlDoRecibo = (r: Recibo) => (r.baixa_id ? `/fisio/fiscal/recibos/baixa/${r.baixa_id}/enviado` : `/fisio/fiscal/recibos/${r.payment_id}/enviado`);

const rotuloRecibo = (r: Recibo) => {
  const numero = r.numero ? ` · ${r.numero}` : '';
  if (r.status === 'enviado') return `enviado${numero}`;
  if (r.status === 'retificar') return `retificar${numero}`;
  return `pendente · CPF …${r.cpf_fim}`;
};

function Recibos({ recibos, podeEditar }: { recibos: Recibo[]; podeEditar: boolean }) {
  // Diálogo do DS no lugar do window.prompt: rótulo, tema e cancelar sem gravar. O número segue
  // opcional (mínimo 0) e o POST é o mesmo de antes.
  const { pedir, dialogo } = useConfirmarAcao();
  const marcar = (r: Recibo) =>
    pedir({
      titulo: `Recibo de ${r.pagador} enviado`,
      descricao: 'Marca este pagamento como enviado no Receita Saúde. O oimpresso não envia nada: confirme só depois de emitir no app ou no Carnê-Leão.',
      rotuloConfirmar: 'Marcar como enviado',
      justificativa: { rotulo: 'Número do recibo no Receita Saúde (opcional)', minimo: 0, maximo: 60 },
      onConfirmar: (numero) =>
        router.post(urlDoRecibo(r), { receipt_number: numero || null }, { preserveScroll: true }),
    });
  // Recibo enviado com erro: marca para retificar no Receita Saúde (UC-FFI-06). Não reenvia nada.
  const retificar = (r: Recibo) =>
    pedir({
      titulo: `Marcar o recibo de ${r.pagador} para retificar?`,
      descricao: 'O recibo sai de "enviado" e volta para a fila como "retificar". A correção é feita por você no Receita Saúde; o oimpresso não reenvia nada.',
      rotuloConfirmar: 'Marcar para retificar',
      perigo: true,
      onConfirmar: () =>
        router.post(urlDoRecibo(r), { marca: 'retificar' }, { preserveScroll: true }),
    });
  if (recibos.length === 0) return <p className="text-sm text-muted-foreground">Nenhum pagamento de paciente neste dia.</p>;
  return (
    <>
    {dialogo}
    <ul className="divide-y rounded-md border">
      {recibos.map((r) => (
        <li key={urlDoRecibo(r)} className="flex flex-wrap items-center gap-3 p-3 text-sm">
          <Link href={`/fisio/pacientes/${r.patient_id}/pacote`} className="min-w-0 flex-1 truncate hover:underline">{r.pagador}</Link>
          <span className="font-mono tabular-nums">{moeda(r.valor)}</span>
          {!r.cpf_ok ? <Badge variant="outline">falta CPF do pagador</Badge>
            : <Badge variant={r.status === 'enviado' ? 'secondary' : r.status === 'retificar' ? 'destructive' : 'outline'}>{rotuloRecibo(r)}</Badge>}
          {podeEditar && r.cpf_ok && r.status !== 'enviado' && <Button size="sm" variant="outline" onClick={() => marcar(r)} aria-label={`Marquei como enviado o recibo de ${r.pagador}`}>Marquei como enviado</Button>}
          {podeEditar && r.status === 'enviado' && <Button size="sm" variant="ghost" onClick={() => retificar(r)} aria-label={`Precisa retificar o recibo de ${r.pagador}`}>Precisa retificar</Button>}
        </li>
      ))}
    </ul>
    </>
  );
}

// Lote do dia no CSV oficial (UC-FFI-08). Form HTML comum: a resposta é o arquivo, não uma página.
function LoteDoDia({ dia, lote }: { dia: string; lote: Lote }) {
  const { errors } = usePage<{ errors: Record<string, string | undefined> }>().props;
  const [ocupacao, setOcupacao] = useState(lote.ocupacao);
  const csrf = typeof document === 'undefined' ? '' : ((document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '');
  const erro = errors.lote ?? errors.cpf_profissional ?? errors.ocupacao ?? errors.registro;
  return (
    <form method="post" action="/fisio/fiscal/lote-receita-saude" data-contract="fisio-fiscal-lote-receita-saude" className="grid gap-3 rounded-md border border-border p-3 text-sm">
      <input type="hidden" name="_token" value={csrf} />
      <input type="hidden" name="dia" value={dia} />
      <input type="hidden" name="ocupacao" value={ocupacao} />
      <p className="font-medium">Lote do dia no layout oficial do Receita Saúde</p>
      <SubNav variant="segmented" ariaLabel="Ocupação no Receita Saúde" value={ocupacao} onChange={setOcupacao}
        items={[{ value: '231', label: '231 · Fisioterapeuta' }, { value: '232', label: '232 · Terapeuta ocupacional' }]} />
      <div className="grid gap-3 sm:grid-cols-2">
        <div className="grid gap-1">
          <Label htmlFor="lote-cpf">CPF do profissional</Label>
          <Input id="lote-cpf" name="cpf_profissional" inputMode="numeric" maxLength={14} autoComplete="off"
            aria-invalid={errors.cpf_profissional ? true : undefined} aria-describedby={erro ? 'lote-erro' : undefined}
            placeholder={lote.tem_cpf ? `usar o salvo · …${lote.cpf_fim ?? ''}` : 'o mesmo do Carnê-Leão'} />
        </div>
        <div className="grid gap-1">
          <Label htmlFor="lote-registro">Registro profissional (CREFITO)</Label>
          <Input id="lote-registro" name="registro" maxLength={15}
            aria-invalid={errors.registro ? true : undefined} aria-describedby={erro ? 'lote-erro' : undefined} defaultValue={lote.registro ?? ''} placeholder="vazio se só um registro ativo" />
        </div>
      </div>
      <FieldError id="lote-erro">{erro}</FieldError>
      <div className="flex flex-wrap items-center gap-3">
        <Button type="submit" variant="outline">Baixar o lote do dia</Button>
        <span className="flex-1 text-xs text-muted-foreground">Entram os recibos pendentes com CPF. Importe no e-CAC › Carnê-Leão › Escrituração › Importar Escrituração, confira em &quot;Analisar Arquivo&quot; e depois marque cada recibo como enviado.</span>
      </div>
    </form>
  );
}

export default function FiscalDoDia({ dia, pode_editar, so_parte, notas, recibos, nfse_fisioterapia, lote }: Props) {
  const estadoNfse = nfse_fisioterapia?.estado ?? 'sem_nfse';
  // A aba lembra a última escolha neste aparelho: quem atende como autônomo não reescolhe todo dia.
  const [aba, setAba] = useState<'pj' | 'pf'>(abaGuardada);
  useEffect(() => { try { window.localStorage.setItem(CHAVE_ABA, aba); } catch { /* aparelho sem armazenamento */ } }, [aba]);
  const hoje = isoLocal(new Date());
  // O controller já aceita ?dia= (FiscalController): navegar só troca a data pedida.
  const irPara = (novo: string) => router.get('/fisio/fiscal', novo === hoje ? {} : { dia: novo }, { preserveState: true });
  return (
    <>
      <FisioAreaHeader active="fiscal" title="Documentos fiscais do dia" subtitle="Cada pagamento recebido no Fisio gera o documento certo para quem atende." />
      <div className="mx-auto grid w-full max-w-4xl gap-4 p-4">
        {so_parte && <p role="note" className="text-sm text-muted-foreground">Esta fila mostra só os recebimentos das contas que você vê. Os outros aparecem para quem vê todas.</p>}
        <SubNav variant="segmented" ariaLabel="Tipo de atendimento" value={aba} onChange={(v) => setAba(v === 'pf' ? 'pf' : 'pj')}
          items={[{ value: 'pj', label: 'Clínica (CNPJ)' }, { value: 'pf', label: 'Autônomo (CPF)' }]} />
        <nav aria-label="Dia dos documentos" className="flex flex-wrap items-center gap-2 text-sm">
          <Button size="sm" variant="ghost" onClick={() => irPara(somarDias(dia, -1))} aria-label="Dia anterior"><ChevronLeft className="size-4" aria-hidden="true" /></Button>
          <p className="min-w-32 text-center font-medium" aria-live="polite">{dia === hoje ? 'Hoje · ' : ''}{new Date(`${dia}T12:00:00`).toLocaleDateString('pt-BR')}</p>
          <Button size="sm" variant="ghost" onClick={() => irPara(somarDias(dia, 1))} disabled={dia >= hoje} aria-label="Próximo dia"><ChevronRight className="size-4" aria-hidden="true" /></Button>
          {dia !== hoje && <Button size="sm" variant="outline" onClick={() => irPara(hoje)}>Voltar para hoje</Button>}
          <span className="text-xs text-muted-foreground">Use para fechar recibos de dias anteriores.</span>
        </nav>

        {aba === 'pj' ? (
          <Card><CardContent className="grid gap-3 pt-6">
            <p className="text-sm text-muted-foreground">Serviço LC 116 item 4.08 (fisioterapia). Emissão pelo módulo NFS-e do oimpresso.</p>
            <div data-contract="fisio-fiscal-nfse-preset" className="flex flex-wrap items-center gap-3 rounded-md border border-border p-3 text-sm">
              {estadoNfse === 'pronta' && (
                <span><Badge variant="secondary">pronta</Badge> NFS-e classificada para fisioterapia: cTribNac 04.08.02, NBS 1.2301.92.00, IBS/CBS com redução de 60% (cClassTrib 200029).</span>
              )}
              {estadoNfse === 'pendente' && (
                <>
                  <span className="flex-1">A NFS-e da clínica ainda não está classificada para fisioterapia no leiaute da reforma (NBS e IBS/CBS).</span>
                  {pode_editar && <Button size="sm" onClick={() => router.post('/fisio/fiscal/nfse-fisioterapia', {}, { preserveScroll: true })}>Deixar pronta</Button>}
                </>
              )}
              {estadoNfse === 'sem_nfse' && (
                <span className="text-muted-foreground">A clínica ainda não configurou a NFS-e (certificado e município). Depois disso, um clique deixa a nota pronta para fisioterapia.</span>
              )}
            </div>
            <Deferred data="notas" fallback={<Skeleton className="h-24 w-full" />}>
              {(notas ?? []).length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma NFS-e de paciente neste dia.</p> : (
                <ul className="divide-y rounded-md border">{(notas ?? []).map((n) => (
                  <li key={n.id} className="grid gap-1 p-3 text-sm">
                    <span className="flex flex-wrap items-center gap-3"><span className="flex-1">{n.tomador}</span>
                      <span className="font-mono">{n.numero ?? '—'}</span><Badge variant={n.status === 'erro' ? 'destructive' : 'secondary'}>{ROTULO_NOTA[n.status] ?? n.status}</Badge></span>
                    {n.erro && <span className="text-destructive">{n.erro} Corrija o contato e reenvie pelo NFS-e.</span>}
                  </li>))}</ul>)}
            </Deferred>
          </CardContent></Card>
        ) : (
          <Card><CardContent className="grid gap-3 pt-6">
            <p className="text-sm text-muted-foreground">Quem atende como pessoa física emite recibo pelo Receita Saúde, obrigatório desde 2025. Sem API pública: confira os dados e envie no app ou no Carnê-Leão.</p>
            <Deferred data="recibos" fallback={<Skeleton className="h-24 w-full" />}>
              <Recibos recibos={recibos ?? []} podeEditar={pode_editar} />
            </Deferred>
            {pode_editar && lote && <LoteDoDia dia={dia} lote={lote} />}
          </CardContent></Card>
        )}
      </div>
    </>
  );
}

FiscalDoDia.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
