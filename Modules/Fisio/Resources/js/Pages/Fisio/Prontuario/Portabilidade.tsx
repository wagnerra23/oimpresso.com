// @memcofre
//   tela: /fisio/prontuario/{id}
//   module: Fisio (com Modules/NucleoPaciente)
//   stories: US-FISIO-100 (UC-FPO-01..05) · E1-09
//   permissao: fisio.access (exportar e baixar) · fisio.editar (importar) · pacote nucleopaciente_module
//
// Prontuário que vai e volta (PR E1 · ADR 0478): o profissional leva o prontuário para o sistema que
// já usa (FHIR em JSON ou PDF legível, com quem assinou cada atendimento) e traz o que tem lá. O que
// chega fica exatamente como veio — a autoria e a assinatura de quem escreveu, nunca de quem importou.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, FileJson, FileText, ShieldCheck, Upload } from 'lucide-react';
import { useState, type DragEvent, type FormEvent, type ReactNode } from 'react';
import FisioAreaHeader from '../_components/FisioAreaHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { fmtDataHoraBr } from '@/Lib/datetime-br';

interface Importado {
  id: number;
  formato: 'fhir' | 'pdf';
  nome: string;
  sha256: string;
  em: string;
  resumo: { recursos: number; tipos: Record<string, number>; autores: string[]; assinaturas: { quem: string; quando: string | null }[]; assinado_digitalmente?: boolean };
}

export interface Props {
  paciente: { id: number; nome: string };
  pode_importar: boolean;
  importados: Importado[];
}

export default function Portabilidade({ paciente, pode_importar, importados }: Props) {
  const form = useForm<{ arquivo: File | null }>({ arquivo: null });
  const base = `/fisio/prontuario/${paciente.id}`;
  const [aviso, setAviso] = useState('');
  const [ok, setOk] = useState('');
  const [arrastando, setArrastando] = useState(false);
  // Confere tamanho e tipo antes de enviar (o servidor segue validando): 20 MB, .json ou .pdf.
  const escolher = (f: File | null) => {
    setOk('');
    if (f && f.size > 20 * 1024 * 1024) { setAviso(`"${f.name}" tem mais de 20 MB. Escolha um arquivo menor.`); form.setData('arquivo', null); return; }
    if (f && !/\.(json|pdf)$/i.test(f.name)) { setAviso(`"${f.name}" não é FHIR (.json) nem PDF.`); form.setData('arquivo', null); return; }
    setAviso('');
    form.setData('arquivo', f);
  };
  const soltar = (e: DragEvent<HTMLElement>) => {
    e.preventDefault();
    setArrastando(false);
    escolher(e.dataTransfer.files?.[0] ?? null);
  };
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    const nome = form.data.arquivo?.name ?? '';
    form.post(`${base}/importar`, { forceFormData: true, preserveScroll: true, onSuccess: () => { form.reset(); setOk(`Prontuário trazido: "${nome}" está na lista abaixo, como chegou.`); } });
  };
  const erro = aviso || form.errors.arquivo;

  return (
    <div data-screen-label="Fisio · Prontuário que vai e volta">
      <FisioAreaHeader title={`Prontuário · ${paciente.nome}`} subtitle="Use junto com o sistema que você já tem, sem trocar"
        actions={<Button variant="outline" asChild><Link href={`/fisio/pacientes/${paciente.id}`}><ArrowLeft className="size-4" aria-hidden="true" /> Ficha</Link></Button>} />
      <div className="grid gap-4 p-4 lg:grid-cols-2">
        <section className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4" aria-labelledby="pp-exportar" data-contract="exportar">
          <h2 id="pp-exportar" className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">Levar para outro sistema</h2>
          <p className="text-sm">Os atendimentos assinados vão com quem assinou, o registro no conselho, a data e o código (sha256) do que foi assinado.</p>
          <div className="flex flex-wrap gap-2">
            <Button asChild><a href={`${base}/exportar.json`}><FileJson className="size-4" aria-hidden="true" /> Baixar em FHIR (JSON)</a></Button>
            <Button variant="outline" asChild><a href={`${base}/exportar.pdf`}><FileText className="size-4" aria-hidden="true" /> Baixar em PDF</a></Button>
          </div>
          <p className="text-xs text-muted-foreground">FHIR R4 é o padrão aceito pela RNDS e pelos prontuários de mercado. Cada download fica registrado.</p>
        </section>

        <section className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4" aria-labelledby="pp-importar" data-contract="importar">
          <h2 id="pp-importar" className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">Trazer de outro sistema</h2>
          {pode_importar ? (
            <form onSubmit={enviar} onDragOver={(e) => { e.preventDefault(); setArrastando(true); }} onDragLeave={() => setArrastando(false)} onDrop={soltar}
              className={`flex flex-col gap-2 rounded-md border-2 border-dashed p-3 ${arrastando ? 'border-primary bg-primary/5' : 'border-transparent'}`}>
              <Label htmlFor="pp-arquivo">Prontuário em FHIR (.json) ou PDF</Label>
              {/* Seletor no idioma e no visual do app (o nativo do navegador vem em inglês). */}
              <input id="pp-arquivo" type="file" className="sr-only" accept=".json,application/json,application/fhir+json,.pdf,application/pdf"
                onChange={(e) => escolher(e.target.files?.[0] ?? null)} aria-describedby={erro ? 'pp-erro' : 'pp-ajuda'} />
              <div className="flex min-w-0 flex-wrap items-center gap-2">
                <Button type="button" variant="outline" onClick={() => document.getElementById('pp-arquivo')?.click()}>
                  <FileText className="size-4" aria-hidden="true" /> Escolher arquivo
                </Button>
                <span className="min-w-0 truncate text-sm text-muted-foreground" aria-live="polite">{form.data.arquivo?.name ?? 'Nenhum arquivo escolhido'}</span>
              </div>
              {erro
                ? <p id="pp-erro" role="alert" className="text-sm text-destructive">{erro}</p>
                : <p id="pp-ajuda" className="text-xs text-muted-foreground">Até 20 MB, ou arraste o arquivo para cá. O arquivo fica como chegou; a assinatura digital do PDF é preservada.</p>}
              <div><Button type="submit" disabled={!form.data.arquivo || form.processing}><Upload className="size-4" aria-hidden="true" /> {form.processing ? 'Enviando…' : 'Trazer prontuário'}</Button></div>
              {ok && <p role="status" className="text-sm text-success">{ok}</p>}
            </form>
          ) : (
            <p className="text-sm text-muted-foreground">Quem edita o prontuário traz arquivos de outro sistema.</p>
          )}
        </section>

        <section className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 lg:col-span-2" aria-labelledby="pp-trazidos" data-contract="importados">
          <h2 id="pp-trazidos" className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">Trazidos de outros sistemas</h2>
          {importados.length === 0 ? (
            <p className="text-sm text-muted-foreground">Nada trazido ainda. Exporte no outro sistema em FHIR ou PDF e traga aqui.</p>
          ) : (
            <ul className="flex flex-col divide-y divide-border">
              {importados.map((i) => (
                <li key={i.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                  <div className="flex min-w-0 flex-col gap-1">
                    <span className="flex items-center gap-2 text-sm font-medium">
                      <Badge variant="neutral">{i.formato === 'fhir' ? 'FHIR' : 'PDF'}</Badge>
                      <span className="truncate">{i.nome}</span>
                    </span>
                    <span className="text-xs text-muted-foreground">
                      {i.formato === 'fhir' ? `${i.resumo.recursos} itens` : 'documento'} · trazido em {fmtDataHoraBr(i.em)} · <span className="font-mono">sha256 {i.sha256.slice(0, 12)}…</span>
                    </span>
                    {i.resumo.autores.length > 0 && <span className="text-xs text-muted-foreground">Autoria: {i.resumo.autores.join(', ')}</span>}
                    {(i.resumo.assinaturas.length > 0 || i.resumo.assinado_digitalmente) && (
                      <span className="flex items-center gap-1 text-xs text-success"><ShieldCheck className="size-3.5" aria-hidden="true" /> {i.resumo.assinado_digitalmente ? 'Assinatura digital preservada' : `${i.resumo.assinaturas.length} assinatura(s) preservada(s)`}</span>
                    )}
                  </div>
                  <Button variant="ghost" size="sm" asChild><a href={`${base}/importados/${i.id}`}><Download className="size-4" aria-hidden="true" /> Baixar como chegou</a></Button>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </div>
  );
}

Portabilidade.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
