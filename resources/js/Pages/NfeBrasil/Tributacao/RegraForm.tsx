// @memcofre tela=/nfe-brasil/tributacao/regras/(create|edit) module=NfeBrasil
//   us: US-NFE-010 fase 2 (Form criar/editar regra NCM)

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { ArrowLeft, Save } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Grid } from '@/Components/layout';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { toast } from 'sonner';

interface Regra {
  id: number;
  ncm: string;
  uf_origem: string;
  uf_destino: string | null;
  cfop: string;
  csosn: string | null;
  cst: string | null;
  aliquota_icms: number;
  aliquota_pis: number;
  aliquota_cofins: number;
  aliquota_ipi: number;
  cst_pis: string | null;
  cst_cofins: string | null;
  mva: number | null;
  fcp: number | null;
  c_class_trib: string | null;
  cst_ibs: string | null;
  cst_cbs: string | null;
  aliquota_ibs: number | null;
  aliquota_cbs: number | null;
}

interface Props {
  regra: Regra | null;
}

const UFS = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];

function RegraForm({ regra }: Props) {
  const editing = regra !== null;
  const [tipoCodigoTributario, setTipoCodigoTributario] = useState<'csosn' | 'cst'>(
    regra?.cst ? 'cst' : 'csosn',
  );

  const form = useForm({
    ncm:             regra?.ncm ?? '',
    uf_origem:       regra?.uf_origem ?? 'SP',
    uf_destino:      regra?.uf_destino ?? '',
    cfop:            regra?.cfop ?? '5102',
    csosn:           regra?.csosn ?? (regra?.cst ? '' : '102'),
    cst:             regra?.cst ?? '',
    aliquota_icms:   regra?.aliquota_icms ?? 0,
    aliquota_pis:    regra?.aliquota_pis ?? 0,
    aliquota_cofins: regra?.aliquota_cofins ?? 0,
    aliquota_ipi:    regra?.aliquota_ipi ?? 0,
    // R-NFE-025b: CST de PIS/COFINS da regra. Vazio = a nota sai com 07, como antes.
    cst_pis:         regra?.cst_pis ?? '',
    cst_cofins:      regra?.cst_cofins ?? '',
    mva:             regra?.mva ?? null,
    fcp:             regra?.fcp ?? null,
    // Reforma tributária (US-FISCAL-021 · UC-NFRF-08). Vazio sai como null pelo
    // ConvertEmptyStringsToNull; as alíquotas têm default 0 na coluna.
    c_class_trib:    regra?.c_class_trib ?? '',
    cst_ibs:         regra?.cst_ibs ?? '',
    cst_cbs:         regra?.cst_cbs ?? '',
    aliquota_ibs:    regra?.aliquota_ibs ?? 0,
    aliquota_cbs:    regra?.aliquota_cbs ?? 0,
  });

  const submit = (e: FormEvent) => {
    e.preventDefault();
    const url = editing ? `/nfe-brasil/tributacao/regras/${regra!.id}` : '/nfe-brasil/tributacao/regras';
    const method = editing ? 'put' : 'post';

    // Limpa o campo do regime que não vale. Pelo transform, e não por setData: o setData só
    // chega ao que o post/put lê depois do próximo render, e o 1º envio saía com CST e CSOSN
    // juntos, que o servidor recusa (UC-NFRF-12).
    const limpo = tipoCodigoTributario === 'csosn' ? 'cst' : 'csosn';
    form.transform((data) => ({ ...data, [limpo]: '' }));

    form[method](url, {
      preserveScroll: true,
      onSuccess: () => toast.success(editing ? 'Regra atualizada.' : 'Regra criada.'),
      onError: (erros) => {
        const n = Object.keys(erros).length;
        toast.error(n === 1 ? 'Um campo precisa de correção — veja o resumo no topo.' : `${n} campos precisam de correção — veja o resumo no topo.`);
        // Leva o foco ao primeiro campo com erro, na ordem em que aparecem na tela.
        const primeiro = ORDEM_CAMPOS.find((k) => k in erros);
        if (primeiro) focarCampo(idDoCampo(primeiro));
      },
    });
  };

  const errosVisiveis = ORDEM_CAMPOS.filter((k) => (form.errors as Record<string, string | undefined>)[k]);

  return (
    <>
      <Head title={editing ? 'Editar regra · Tributação' : 'Nova regra · Tributação'} />

      <div className="p-6 max-w-3xl mx-auto space-y-6">
        <header className="flex items-start justify-between gap-3">
          <div>
            <h1 className="text-2xl font-semibold tracking-tight">
              {editing ? 'Editar regra tributária' : 'Nova regra tributária'}
            </h1>
            <p className="text-sm text-muted-foreground mt-1">
              {editing ? 'Atualize a regra existente.' : 'Cadastre uma regra (Nível 2 ou 3 do cascade ARQ-0006).'}
            </p>
          </div>
          <Button variant="outline" size="sm" asChild>
            <Link href="/nfe-brasil/tributacao">
              <ArrowLeft className="h-4 w-4 mr-1.5" /> Voltar
            </Link>
          </Button>
        </header>

        {errosVisiveis.length > 0 && (
          <div
            role="alert"
            data-contract="regra-erros-resumo"
            className="rounded-md border border-destructive/40 bg-destructive-soft px-4 py-3 text-sm"
          >
            <p className="font-medium text-destructive">
              {errosVisiveis.length === 1 ? 'Corrija o campo abaixo para salvar:' : `Corrija os ${errosVisiveis.length} campos abaixo para salvar:`}
            </p>
            <ul className="mt-1.5 list-disc pl-5 space-y-0.5">
              {errosVisiveis.map((k) => (
                <li key={k}>
                  <button
                    type="button"
                    className="underline underline-offset-2 text-left hover:text-destructive"
                    onClick={() => focarCampo(idDoCampo(k))}
                  >
                    {ROTULO_CAMPO[k] ?? k}
                  </button>
                  {': '}
                  {(form.errors as Record<string, string | undefined>)[k]}
                </li>
              ))}
            </ul>
          </div>
        )}

        <form onSubmit={submit}>
          <Card>
            <CardHeader>
              <CardTitle className="text-base">Identificação</CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div className="space-y-1.5 sm:col-span-1">
                  <Label htmlFor="ncm">NCM (8 dígitos) *</Label>
                  <Input
                    id="ncm"
                    value={form.data.ncm}
                    onChange={(e) => form.setData('ncm', e.target.value.replace(/\D/g, '').slice(0, 8))}
                    placeholder="49019900"
                    className="font-mono"
                    aria-invalid={form.errors.ncm ? true : undefined}
                    aria-describedby={form.errors.ncm ? 'ncm-erro' : undefined}
                  />
                  {form.errors.ncm && <p id="ncm-erro" className="text-xs text-destructive">{form.errors.ncm}</p>}
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="uf_origem">UF Origem *</Label>
                  <Select value={form.data.uf_origem} onValueChange={(v) => form.setData('uf_origem', v)}>
                    <SelectTrigger id="uf_origem"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      {UFS.map((uf) => <SelectItem key={uf} value={uf}>{uf}</SelectItem>)}
                    </SelectContent>
                  </Select>
                  {form.errors.uf_origem && <p className="text-xs text-destructive">{form.errors.uf_origem}</p>}
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="uf_destino">UF Destino (vazio = todas)</Label>
                  <Select
                    value={form.data.uf_destino ?? ''}
                    onValueChange={(v) => form.setData('uf_destino', v === 'TODAS' ? '' : v)}
                  >
                    <SelectTrigger id="uf_destino">
                      <SelectValue placeholder="Todas (Nível 3)" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="TODAS">Todas (Nível 3)</SelectItem>
                      {UFS.map((uf) => <SelectItem key={uf} value={uf}>{uf} (Nível 2)</SelectItem>)}
                    </SelectContent>
                  </Select>
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div className="space-y-1.5">
                  <Label htmlFor="cfop">CFOP (4 dígitos) *</Label>
                  <Input
                    id="cfop"
                    value={form.data.cfop}
                    onChange={(e) => form.setData('cfop', e.target.value.replace(/\D/g, '').slice(0, 4))}
                    placeholder="5102"
                    className="font-mono"
                    aria-invalid={form.errors.cfop ? true : undefined}
                    aria-describedby={form.errors.cfop ? 'cfop-erro' : undefined}
                  />
                  {form.errors.cfop && <p id="cfop-erro" className="text-xs text-destructive">{form.errors.cfop}</p>}
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="regime_codigo">Regime</Label>
                  <Select value={tipoCodigoTributario} onValueChange={(v) => setTipoCodigoTributario(v as 'csosn' | 'cst')}>
                    <SelectTrigger id="regime_codigo"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      <SelectItem value="csosn">Simples (CSOSN)</SelectItem>
                      <SelectItem value="cst">Normal (CST)</SelectItem>
                    </SelectContent>
                  </Select>
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="codigo">{tipoCodigoTributario === 'csosn' ? 'CSOSN' : 'CST'} *</Label>
                  <Input
                    id="codigo"
                    value={tipoCodigoTributario === 'csosn' ? form.data.csosn : form.data.cst}
                    onChange={(e) => form.setData(
                      tipoCodigoTributario,
                      e.target.value.replace(/\D/g, '').slice(0, 3),
                    )}
                    placeholder={tipoCodigoTributario === 'csosn' ? '102' : '000'}
                    className="font-mono"
                    aria-invalid={form.errors[tipoCodigoTributario] ? true : undefined}
                    aria-describedby={form.errors[tipoCodigoTributario] ? 'codigo-erro' : undefined}
                  />
                  {form.errors[tipoCodigoTributario] && (
                    <p id="codigo-erro" className="text-xs text-destructive">{form.errors[tipoCodigoTributario]}</p>
                  )}
                </div>
              </div>
            </CardContent>
          </Card>

          <Card className="mt-4">
            <CardHeader>
              <CardTitle className="text-base">Alíquotas</CardTitle>
              <p className="text-xs text-muted-foreground">Em decimal: 0.18 = 18%, 0.0065 = 0,65%.</p>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <FieldDecimal
                  id="aliquota_icms" label="ICMS"
                  value={form.data.aliquota_icms}
                  onChange={(v) => form.setData('aliquota_icms', v)}
                  error={form.errors.aliquota_icms}
                />
                <FieldDecimal
                  id="aliquota_pis" label="PIS"
                  value={form.data.aliquota_pis}
                  onChange={(v) => form.setData('aliquota_pis', v)}
                  error={form.errors.aliquota_pis}
                />
                <FieldDecimal
                  id="aliquota_cofins" label="COFINS"
                  value={form.data.aliquota_cofins}
                  onChange={(v) => form.setData('aliquota_cofins', v)}
                  error={form.errors.aliquota_cofins}
                />
                <FieldDecimal
                  id="aliquota_ipi" label="IPI"
                  value={form.data.aliquota_ipi}
                  onChange={(v) => form.setData('aliquota_ipi', v)}
                  error={form.errors.aliquota_ipi}
                />
              </div>
              <Grid cols={4} gap={4}>
                <FieldCodigo
                  id="cst_pis" label="CST PIS (opcional)" digitos={2} placeholder="07"
                  value={form.data.cst_pis}
                  onChange={(v) => form.setData('cst_pis', v)}
                  error={form.errors.cst_pis}
                />
                <FieldCodigo
                  id="cst_cofins" label="CST COFINS (opcional)" digitos={2} placeholder="07"
                  value={form.data.cst_cofins}
                  onChange={(v) => form.setData('cst_cofins', v)}
                  error={form.errors.cst_cofins}
                />
                <p className="col-span-2 self-end text-xs text-muted-foreground">
                  01 tributado · 06 alíquota zero · 49 outras. Vazio: a nota sai com 07 (isento).
                </p>
              </Grid>
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <FieldDecimal
                  id="mva" label="MVA (opcional)"
                  value={form.data.mva ?? 0}
                  onChange={(v) => form.setData('mva', v)}
                  error={form.errors.mva}
                  optional
                  dica="Margem de valor agregado da substituição tributária (ICMS-ST)."
                />
                <FieldDecimal
                  id="fcp" label="FCP (opcional)"
                  value={form.data.fcp ?? 0}
                  onChange={(v) => form.setData('fcp', v)}
                  error={form.errors.fcp}
                  optional
                  dica="Fundo de Combate à Pobreza, cobrado junto com o ICMS em algumas UFs."
                />
              </div>
            </CardContent>
          </Card>

          <Card className="mt-4">
            <CardHeader>
              <CardTitle className="text-base">Reforma tributária</CardTitle>
              <p className="text-xs text-muted-foreground">
                IBS e CBS. Os códigos andam juntos: com cClassTrib, informe também os dois CST.
              </p>
            </CardHeader>
            <CardContent className="space-y-4">
              <Grid cols={3} gap={4}>
                <FieldCodigo
                  id="c_class_trib" label="cClassTrib (6 dígitos)" digitos={6} placeholder="000001"
                  value={form.data.c_class_trib}
                  onChange={(v) => form.setData('c_class_trib', v)}
                  error={form.errors.c_class_trib}
                />
                <FieldCodigo
                  id="cst_ibs" label="CST IBS (3 dígitos)" digitos={3} placeholder="000"
                  value={form.data.cst_ibs}
                  onChange={(v) => form.setData('cst_ibs', v)}
                  error={form.errors.cst_ibs}
                />
                <FieldCodigo
                  id="cst_cbs" label="CST CBS (3 dígitos)" digitos={3} placeholder="000"
                  value={form.data.cst_cbs}
                  onChange={(v) => form.setData('cst_cbs', v)}
                  error={form.errors.cst_cbs}
                />
              </Grid>
              <Grid cols={4} gap={4}>
                <FieldDecimal
                  id="aliquota_ibs" label="IBS"
                  value={form.data.aliquota_ibs}
                  onChange={(v) => form.setData('aliquota_ibs', v)}
                  error={form.errors.aliquota_ibs}
                  optional
                />
                <FieldDecimal
                  id="aliquota_cbs" label="CBS"
                  value={form.data.aliquota_cbs}
                  onChange={(v) => form.setData('aliquota_cbs', v)}
                  error={form.errors.aliquota_cbs}
                  optional
                />
              </Grid>
            </CardContent>
          </Card>

          <div className="flex justify-end gap-2 mt-4">
            <Button asChild type="button" variant="outline">
              <Link href="/nfe-brasil/tributacao">Cancelar</Link>
            </Button>
            <Button type="submit" disabled={form.processing}>
              <Save className="h-4 w-4 mr-1.5" />
              {form.processing ? 'Salvando…' : (editing ? 'Atualizar' : 'Criar')}
            </Button>
          </div>
        </form>
      </div>
    </>
  );
}

/** Ordem dos campos na tela — usada no resumo de erros e para levar o foco ao primeiro. */
const ORDEM_CAMPOS = [
  'ncm', 'uf_origem', 'uf_destino', 'cfop', 'csosn', 'cst',
  'aliquota_icms', 'aliquota_pis', 'aliquota_cofins', 'aliquota_ipi', 'cst_pis', 'cst_cofins',
  'mva', 'fcp', 'c_class_trib', 'cst_ibs', 'cst_cbs', 'aliquota_ibs', 'aliquota_cbs',
] as const;

const ROTULO_CAMPO: Record<string, string> = {
  ncm: 'NCM', uf_origem: 'UF de origem', uf_destino: 'UF de destino', cfop: 'CFOP',
  csosn: 'CSOSN', cst: 'CST', aliquota_icms: 'Alíquota ICMS', aliquota_pis: 'Alíquota PIS',
  aliquota_cofins: 'Alíquota COFINS', aliquota_ipi: 'Alíquota IPI', cst_pis: 'CST PIS',
  cst_cofins: 'CST COFINS', mva: 'MVA', fcp: 'FCP', c_class_trib: 'Classificação tributária',
  cst_ibs: 'CST IBS', cst_cbs: 'CST CBS', aliquota_ibs: 'Alíquota IBS', aliquota_cbs: 'Alíquota CBS',
};

/** CSOSN e CST dividem o mesmo campo na tela. */
function idDoCampo(chave: string): string {
  return chave === 'csosn' || chave === 'cst' ? 'codigo' : chave;
}

function focarCampo(id: string) {
  const el = document.getElementById(id);
  if (!el) return;
  el.scrollIntoView({ block: 'center', behavior: 'smooth' });
  (el as HTMLElement).focus({ preventScroll: true });
}

function FieldDecimal({
  id, label, value, onChange, error, optional, dica,
}: {
  id: string; label: string; value: number;
  onChange: (v: number) => void; error?: string; optional?: boolean; dica?: string;
}) {
  const descritores = [dica ? `${id}-dica` : null, error ? `${id}-erro` : null].filter(Boolean).join(' ') || undefined;
  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}{!optional && ' *'}</Label>
      <Input
        id={id}
        type="number"
        step="0.0001"
        min={0}
        max={1}
        value={value}
        onChange={(e) => onChange(parseFloat(e.target.value) || 0)}
        className="font-mono"
        aria-invalid={error ? true : undefined}
        aria-describedby={descritores}
      />
      {dica && <p id={`${id}-dica`} className="text-xs text-muted-foreground">{dica}</p>}
      {error && <p id={`${id}-erro`} className="text-xs text-destructive">{error}</p>}
    </div>
  );
}

function FieldCodigo({
  id, label, digitos, placeholder, value, onChange, error,
}: {
  id: string; label: string; digitos: number; placeholder: string; value: string;
  onChange: (v: string) => void; error?: string;
}) {
  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}</Label>
      <Input
        id={id}
        value={value}
        onChange={(e) => onChange(e.target.value.replace(/\D/g, '').slice(0, digitos))}
        placeholder={placeholder}
        className="font-mono"
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? `${id}-erro` : undefined}
      />
      {error && <p id={`${id}-erro`} className="text-xs text-destructive">{error}</p>}
    </div>
  );
}

RegraForm.layout = (page: React.ReactNode) => (
  <AppShellV2
    title="Regra tributária · NF-e Brasil"
    breadcrumbItems={[{ label: 'NF-e Brasil' }, { label: 'Tributação' }, { label: 'Regra' }]}
  >
    {page}
  </AppShellV2>
);

export default RegraForm;
