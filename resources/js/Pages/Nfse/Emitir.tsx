// @memcofre
//   tela: /nfse/emitir
//   module: NFSe
//   stories: US-NFSE-009 · US-NFSE-025 (atendimento domiciliar, UC-NFSEM-07)
//   permissao: nfse.emit

import AppShellV2 from '@/Layouts/AppShellV2';
import type { ReactNode } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { AlertCircle, ArrowLeft, FilePlus, Send, ShoppingCart, User, Calendar, DollarSign } from 'lucide-react';

import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Switch } from '@/Components/ui/switch';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Inline } from '@/Components/layout';
import AcaoDaRecusa, { type Acao } from '@/Components/NfeBrasil/AcaoDaRecusa';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';

import { percentual } from '@/Pages/Fiscal/_lib/fiscal-helpers';
import NfseMoldura from './_components/NfseMoldura';
import RetencoesEObra from './_components/RetencoesEObra';
import { retencoesDeclaradas } from './_components/retencoesDeclaradas';

interface Config {
  lc116_codigo_default: string | null;
  aliquota_iss: number | null;
  ambiente: string;
  cert_valido: boolean;
  cert_expira: string | null;
  /** cIndOp padrão da empresa (leiaute RTC); 0301xx = serviço presencial, aceita atendimento domiciliar. */
  ibscbs_cindop?: string | null;
}

interface Venda {
  transaction_id: number;
  invoice_no: string | null;
  transaction_date: string | null;
  contact_nome: string;
  contact_cnpj: string | null;
  contact_cpf: string | null;
  contact_email: string | null;
  final_total: number;
  /** Com `?separada=1`, mercadoria na venda ou serviço de código próprio: a parte de serviço da venda, ou por que ela não pode sair (UC-NFSEM-08). */
  servico?: { total?: number; descricao?: string; lc116?: string | null; aliquota_iss?: string | null; restam?: number; recusa?: string };
}

interface Props {
  config: Config | null;
  venda?: Venda | null;
  flash?: { success: boolean; msg: string; acao?: Acao } | null;
  /** R-NFSE-006: subitens LC 116 ("7.10") com mais de um desdobro nacional — Anexo B oficial. */
  desdobrosNacionais?: Record<string, { codigo: string; descricao: string }[]>;
  /** Pacote Fiscal + `fiscal.nfse.view`: a tela entra na moldura do Fiscal, com as abas. */
  abasFiscal?: boolean;
  /** Funções da empresa que mudam este formulário: `nfse_inss_irrf` e `nfse_obra`. */
  funcoes?: string[];
}

/** "07.10" e "7.10" viram "7.10", a chave da tabela de desdobros. */
function chaveLc116(v: string): string {
  const m = v.trim().match(/^(\d{1,2})\.(\d{1,2})$/);
  return m ? `${Number(m[1])}.${(m[2] ?? '').padStart(2, '0')}` : '';
}

const brl = (v: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v);

/** Campos do formulário na ordem em que aparecem — resumo de erros e foco no primeiro. */
const CAMPOS_NA_ORDEM = [
  'competencia', 'tomador_nome', 'tomador_cnpj', 'tomador_cpf', 'tomador_email',
  'descricao', 'lc116_codigo', 'ctrib_nac', 'valor_servicos', 'aliquota_iss', 'municipio_prestacao',
] as const;

const ROTULO_CAMPO: Record<(typeof CAMPOS_NA_ORDEM)[number], string> = {
  competencia: 'Competência', tomador_nome: 'Nome / Razão Social', tomador_cnpj: 'CNPJ',
  tomador_cpf: 'CPF', tomador_email: 'E-mail', descricao: 'Descrição',
  lc116_codigo: 'Código LC 116/2003', ctrib_nac: 'Desdobro nacional do serviço',
  valor_servicos: 'Valor dos serviços', aliquota_iss: 'Alíquota ISS',
  municipio_prestacao: 'Cidade do serviço',
};

function focarCampo(id: string) {
  const el = document.getElementById(id);
  if (!el) return;
  el.scrollIntoView({ block: 'center', behavior: 'smooth' });
  el.focus({ preventScroll: true });
}

export default function NfseEmitir({ config, venda, flash, desdobrosNacionais, abasFiscal = false, funcoes = [] }: Props) {
  const today = new Date();
  const mesAtual = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}`;

  const servico = venda?.servico;

  const { data, setData, post, processing, errors } = useForm({
    competencia:    venda?.transaction_date ?? mesAtual,
    tomador_nome:   venda?.contact_nome ?? '',
    tomador_cnpj:   venda?.contact_cnpj ?? '',
    tomador_cpf:    venda?.contact_cpf ?? '',
    tomador_email:  venda?.contact_email ?? '',
    descricao:      servico ? servico.descricao ?? '' : venda ? `Serviços referentes à venda ${venda.invoice_no ?? '#' + venda.transaction_id}` : '',
    lc116_codigo:   servico?.lc116 ?? config?.lc116_codigo_default ?? '1.05',
    valor_servicos: servico ? String(servico.total ?? '') : venda ? String(venda.final_total) : '',
    // O ISS do serviço da nota; o que ainda não foi preenchido abre vazio (UC-NFSEM-19).
    aliquota_iss:   servico?.aliquota_iss !== undefined ? servico.aliquota_iss ?? '' : config?.aliquota_iss != null ? String(config.aliquota_iss) : '', // sem alíquota na empresa, o operador informa
    iss_retido:     false as boolean,
    retencao_federal_sujeito: false as boolean,
    atendimento_domiciliar: false as boolean,
    ctrib_nac:      '',
    municipio_prestacao: '',
    inss: '',
    irrf: '',
    material_inss: '',
    material_iss: '',
    obra: { cno: '', cep: '', endereco: '', numero: '', bairro: '' },
    transaction_id: venda?.transaction_id ?? null as number | null,
  });

  const opcoesDesdobro = desdobrosNacionais?.[chaveLc116(data.lc116_codigo)] ?? [];

  const valorNum  = parseFloat(data.valor_servicos) || 0;
  const aliqNum   = parseFloat(data.aliquota_iss)   || 0;
  const valorIss  = (valorNum - (funcoes.includes('nfse_obra') ? parseFloat(data.material_iss) || 0 : 0)) * aliqNum;
  const retido    = funcoes.includes('nfse_inss_irrf') && data.tomador_cnpj ? retencoesDeclaradas(valorNum, data) : { inss: 0, irrf: 0 };
  const valorLiq  = (data.iss_retido ? valorNum - valorIss : valorNum) - retido.inss - retido.irrf;

  const certAlerta = config && !config.cert_valido;
  const semConfig  = !config;

  function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    post('/nfse/emitir', {
      preserveScroll: true,
      // Leva o foco ao primeiro campo com erro, na ordem da tela; o resumo no topo lista todos.
      onError: (erros) => {
        const primeiro = CAMPOS_NA_ORDEM.find((k) => k in erros);
        if (primeiro) focarCampo(primeiro);
      },
    });
  }

  const errosVisiveis = CAMPOS_NA_ORDEM.filter((k) => (errors as Record<string, string | undefined>)[k]);
  const motivoBloqueio = semConfig
    ? 'Emissão bloqueada: o módulo NFSe não está configurado para esta empresa.'
    : certAlerta
      ? 'Emissão bloqueada: falta um certificado digital válido.'
      : servico?.recusa
        ? 'Emissão bloqueada: veja o aviso da venda no topo.'
        : null;

  return (
    <>
      <Head title="Emitir Nota Fiscal de Serviço" />
      <NfseMoldura
        abasFiscal={abasFiscal}
        leading={<FilePlus size={18} aria-hidden="true" />}
        title="Emitir NFS-e"
        subtitle={`Ambiente: ${config?.ambiente === 'producao' ? 'Produção' : 'Homologação (testes)'}`}
        actions={
          <Button variant="outline" size="sm" onClick={() => router.visit('/nfse')}>
            <ArrowLeft size={14} className="mr-1" />
            Voltar
          </Button>
        }
      >

        {flash && (
          <div className={`rounded-lg px-4 py-3 text-sm border ${
            flash.success
              ? 'bg-[color:var(--accent-soft)] border-[color:var(--accent-2)] text-[color:var(--text)]'
              : 'bg-destructive/10 border-destructive/30 text-destructive'
          }`}>
            {flash.msg} <AcaoDaRecusa acao={flash.acao} />
          </div>
        )}

        {(semConfig || certAlerta) && (
          <div className="flex items-start gap-3 rounded-lg border border-warning/20 bg-warning-soft px-4 py-3 text-sm text-warning-fg">
            <AlertCircle size={16} className="shrink-0 mt-0.5" />
            <div>
              {semConfig
                ? 'Falta configurar a NFS-e desta empresa: a cidade, o regime e o certificado.'
                : 'Certificado digital expirado ou ausente. Envie o certificado A1 em Fiscal › Configuração › Certificado (o mesmo da NF-e).'}
              {semConfig && (
                <div className="mt-2">
                  <Button type="button" size="sm" variant="outline" onClick={() => router.visit('/fiscal/config?tab=ambiente')}>
                    Configurar a NFS-e
                  </Button>
                </div>
              )}
              {!semConfig && certAlerta && (
                <div className="mt-2">
                  <Button type="button" size="sm" variant="outline" onClick={() => router.visit('/fiscal/config?tab=cert')}>
                    Enviar certificado agora
                  </Button>
                </div>
              )}
            </div>
          </div>
        )}

        {servico?.recusa && (
          <Inline role="alert" data-contract="nfse-recusa-venda" gap={3} align="start" className="rounded-lg border border-warning/20 bg-warning-soft px-4 py-3 text-sm text-warning-fg">
            <AlertCircle size={16} className="shrink-0 mt-0.5" />
            <span>{servico.recusa}</span>
          </Inline>
        )}

        {(servico?.restam ?? 0) > 0 && (
          <Inline role="status" data-contract="nfse-restam" gap={3} align="start" className="rounded-lg border border-warning/20 bg-warning-soft px-4 py-3 text-sm text-warning-fg">
            <AlertCircle size={16} className="shrink-0 mt-0.5" />
            <span>Esta venda tem serviços com códigos diferentes, e cada código sai em uma nota. Esta é do código {servico?.lc116}; depois dela {servico?.restam === 1 ? 'falta mais uma' : `faltam mais ${servico?.restam}`}: abra o formulário pela venda de novo.</span>
          </Inline>
        )}

        {config?.cert_expira && config.cert_valido && (
          <div className="flex items-center gap-2 text-xs text-[color:var(--text-mute)]">
            <span className="inline-block h-2 w-2 rounded-full bg-success" />
            Certificado válido até {config.cert_expira}
          </div>
        )}

        {/* Layout de 2 colunas: formulário + painel venda vinculada */}
        <div className="flex flex-col-reverse gap-5 lg:flex-row lg:items-start" data-contract="nfse-emitir-colunas">

          {/* Formulário principal */}
          <form onSubmit={handleSubmit} className="min-w-0 space-y-5 lg:flex-1">

            {errosVisiveis.length > 0 && (
              <div
                role="alert"
                data-contract="nfse-erros-resumo"
                className="rounded-lg border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm"
              >
                <p className="font-medium text-destructive">
                  {errosVisiveis.length === 1 ? 'Corrija o campo abaixo para emitir:' : `Corrija os ${errosVisiveis.length} campos abaixo para emitir:`}
                </p>
                <ul className="mt-1.5 list-disc pl-5 space-y-0.5">
                  {errosVisiveis.map((k) => (
                    <li key={k}>
                      <button type="button" className="underline underline-offset-2 text-left" onClick={() => focarCampo(k)}>
                        {ROTULO_CAMPO[k]}
                      </button>
                      {': '}
                      {(errors as Record<string, string | undefined>)[k]}
                    </li>
                  ))}
                </ul>
              </div>
            )}

            {/* Período */}
            <Card>
              <CardHeader className="pb-3">
                <CardTitle className="text-sm font-medium">Competência</CardTitle>
              </CardHeader>
              <CardContent>
                <div className="max-w-xs">
                  <Input
                    id="competencia"
                    aria-label="Competência"
                    type="month"
                    value={data.competencia}
                    onChange={(e) => setData('competencia', e.target.value)}
                    required
                  />
                  {errors.competencia && <p className="text-xs text-destructive mt-1">{errors.competencia}</p>}
                </div>
              </CardContent>
            </Card>

            {/* Tomador */}
            <Card>
              <CardHeader className="pb-3">
                <CardTitle className="text-sm font-medium">Tomador do serviço</CardTitle>
              </CardHeader>
              <CardContent className="space-y-3">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div className="sm:col-span-2">
                    <Label htmlFor="tomador_nome" className="text-xs">Nome / Razão Social *</Label>
                    <Input
                      id="tomador_nome"
                      value={data.tomador_nome}
                      onChange={(e) => setData('tomador_nome', e.target.value)}
                      placeholder="Ex.: Empresa ABC Ltda"
                      required
                      maxLength={150}
                      className="mt-1"
                    />
                    {errors.tomador_nome && <p className="text-xs text-destructive mt-1">{errors.tomador_nome}</p>}
                  </div>

                  <div>
                    <Label htmlFor="tomador_cnpj" className="text-xs">CNPJ</Label>
                    <Input
                      id="tomador_cnpj"
                      value={data.tomador_cnpj}
                      onChange={(e) => setData('tomador_cnpj', e.target.value)}
                      placeholder="00.000.000/0000-00" // pii-allowlist máscara visual de input
                      className="mt-1"
                    />
                    {errors.tomador_cnpj && <p className="text-xs text-destructive mt-1">{errors.tomador_cnpj}</p>}
                  </div>

                  <div>
                    <Label htmlFor="tomador_cpf" className="text-xs">CPF</Label>
                    <Input
                      id="tomador_cpf"
                      value={data.tomador_cpf}
                      onChange={(e) => setData('tomador_cpf', e.target.value)}
                      placeholder="000.000.000-00" // pii-allowlist máscara visual de input
                      className="mt-1"
                    />
                    {errors.tomador_cpf && <p className="text-xs text-destructive mt-1">{errors.tomador_cpf}</p>}
                  </div>

                  <div className="sm:col-span-2">
                    <Label htmlFor="tomador_email" className="text-xs">E-mail</Label>
                    <Input
                      id="tomador_email"
                      type="email"
                      value={data.tomador_email}
                      onChange={(e) => setData('tomador_email', e.target.value)}
                      placeholder="cliente@empresa.com"
                      className="mt-1"
                    />
                    {errors.tomador_email && <p className="text-xs text-destructive mt-1">{errors.tomador_email}</p>}
                  </div>
                </div>
              </CardContent>
            </Card>

            {/* Serviço */}
            <Card>
              <CardHeader className="pb-3">
                <CardTitle className="text-sm font-medium">Serviço prestado</CardTitle>
              </CardHeader>
              <CardContent className="space-y-3">
                <div>
                  <Label htmlFor="descricao" className="text-xs">Descrição *</Label>
                  <Textarea
                    id="descricao"
                    value={data.descricao}
                    onChange={(e) => setData('descricao', e.target.value)}
                    placeholder="Descreva o serviço prestado..."
                    required
                    maxLength={2000}
                    rows={3}
                    className="mt-1 resize-none"
                  />
                  <p className="text-xs text-[color:var(--text-mute)] mt-0.5 text-right">
                    {data.descricao.length}/2000
                  </p>
                  {errors.descricao && <p className="text-xs text-destructive">{errors.descricao}</p>}
                </div>

                <div>
                  <Label htmlFor="lc116_codigo" className="text-xs">Código LC 116/2003 *</Label>
                  <Input
                    id="lc116_codigo"
                    value={data.lc116_codigo}
                    onChange={(e) => {
                      setData('lc116_codigo', e.target.value);
                      setData('ctrib_nac', '');
                    }}
                    placeholder="1.05"
                    maxLength={5}
                    className="mt-1 max-w-xs"
                    required
                  />
                  <p className="text-xs text-[color:var(--text-mute)] mt-0.5">
                    Ex.: 1.05 licenciamento software · 1.07 suporte técnico
                  </p>
                  {errors.lc116_codigo && <p className="text-xs text-destructive mt-1">{errors.lc116_codigo}</p>}
                </div>

                {opcoesDesdobro.length > 0 && (
                  <div>
                    <Label htmlFor="ctrib_nac" className="text-xs">Desdobro nacional do serviço *</Label>
                    <Select value={data.ctrib_nac} onValueChange={(v) => setData('ctrib_nac', v)}>
                      <SelectTrigger id="ctrib_nac" className="mt-1" aria-label="Desdobro nacional do serviço">
                        <SelectValue placeholder="Escolha qual destes serviços foi prestado" />
                      </SelectTrigger>
                      <SelectContent>
                        {opcoesDesdobro.map((o) => (
                          <SafeSelectItem key={o.codigo} value={o.codigo}>
                            {o.codigo} · {o.descricao}
                          </SafeSelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    <p className="text-xs text-[color:var(--text-mute)] mt-0.5">
                      Este item da LC 116 tem {opcoesDesdobro.length} códigos na lista de serviços nacional.
                    </p>
                    {errors.ctrib_nac && <p className="text-xs text-destructive mt-1">{errors.ctrib_nac}</p>}
                  </div>
                )}
              </CardContent>
            </Card>

            {/* Valores */}
            <Card>
              <CardHeader className="pb-3">
                <CardTitle className="text-sm font-medium">Valores e tributação</CardTitle>
              </CardHeader>
              <CardContent className="space-y-3">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <Label htmlFor="valor_servicos" className="text-xs">Valor dos serviços (R$) *</Label>
                    <Input
                      id="valor_servicos"
                      type="number"
                      step="0.01"
                      min="0.01"
                      value={data.valor_servicos}
                      onChange={(e) => setData('valor_servicos', e.target.value)}
                      placeholder="0,00"
                      required
                      className="mt-1"
                    />
                    {errors.valor_servicos && <p className="text-xs text-destructive mt-1">{errors.valor_servicos}</p>}
                  </div>

                  <div>
                    <Label htmlFor="aliquota_iss" className="text-xs">Alíquota ISS *</Label>
                    <div className="flex items-center gap-2 mt-1">
                      <Input
                        id="aliquota_iss"
                        type="number"
                        step="0.0001"
                        min="0"
                        max="1"
                        value={data.aliquota_iss}
                        onChange={(e) => setData('aliquota_iss', e.target.value)}
                        className="w-28"
                        required
                      />
                      <span className="shrink-0 whitespace-nowrap text-sm text-[color:var(--text-mute)]">
                        = {percentual(aliqNum * 100)}
                      </span>
                    </div>
                    {errors.aliquota_iss && <p className="text-xs text-destructive mt-1">{errors.aliquota_iss}</p>}
                  </div>
                </div>

                <div>
                  <Label htmlFor="municipio_prestacao" className="text-xs">Cidade do serviço, se não for a da empresa</Label>
                  <Input
                    id="municipio_prestacao"
                    value={data.municipio_prestacao}
                    onChange={(e) => setData('municipio_prestacao', e.target.value)}
                    placeholder="Florianópolis/SC"
                    className="mt-1"
                  />
                  {errors.municipio_prestacao && <p className="text-xs text-destructive mt-1">{errors.municipio_prestacao}</p>}
                </div>

                <div className="flex items-center gap-3 pt-1">
                  <Switch
                    id="iss_retido"
                    checked={data.iss_retido}
                    onCheckedChange={(v) => setData('iss_retido', v)}
                  />
                  <Label htmlFor="iss_retido" className="text-sm cursor-pointer">
                    ISS retido na fonte pelo tomador
                  </Label>
                </div>

                {config?.ibscbs_cindop?.startsWith('0301') && (
                  <div data-contract="nfse-emitir-domiciliar">
                    <Inline gap={3} align="start">
                      <Switch
                        id="atendimento_domiciliar"
                        checked={data.atendimento_domiciliar}
                        onCheckedChange={(v) => setData('atendimento_domiciliar', v)}
                        className="mt-0.5"
                      />
                      <div>
                        <Label htmlFor="atendimento_domiciliar" className="text-sm cursor-pointer">
                          Atendimento domiciliar (serviço feito na casa do cliente)
                        </Label>
                        <p className="text-xs text-[color:var(--text-mute)] mt-0.5">
                          Só esta nota sai com o indicador da operação 030102. O padrão da empresa ({config.ibscbs_cindop}) não muda.
                        </p>
                      </div>
                    </Inline>
                  </div>
                )}

                <Inline gap={3} align="start">
                  <Switch
                    id="retencao_federal_sujeito"
                    checked={data.retencao_federal_sujeito}
                    onCheckedChange={(v) => setData('retencao_federal_sujeito', v)}
                    className="mt-0.5"
                  />
                  <div>
                    <Label htmlFor="retencao_federal_sujeito" className="text-sm cursor-pointer">
                      Serviço sujeito à retenção de PIS/COFINS/CSLL (Lei 10.833/2003, art. 30)
                    </Label>
                    <p className="text-xs text-[color:var(--text-mute)] mt-0.5">
                      A retenção é calculada no envio, pelo regime tributário da empresa. Só vale para tomador com CNPJ.
                    </p>
                  </div>
                </Inline>

                {funcoes.length > 0 && (
                  <RetencoesEObra funcoes={funcoes} data={data} setData={setData} errors={errors as Record<string, string | undefined>} />
                )}

                {/* Resumo financeiro */}
                {valorNum > 0 && (
                  <div className="rounded-lg bg-[color:var(--bg-2)] border border-[color:var(--border)] p-4 grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm mt-2">
                    <div>
                      <p className="text-xs text-[color:var(--text-mute)]">Valor serviços</p>
                      <p className="font-semibold tabular-nums">{brl(valorNum)}</p>
                    </div>
                    <div>
                      <p className="text-xs text-[color:var(--text-mute)]">ISS ({percentual(aliqNum * 100)})</p>
                      <p className="font-semibold tabular-nums text-amber-600 dark:text-amber-400">
                        {brl(valorIss)}
                        {data.iss_retido && <span className="text-xs font-normal ml-1">(retido)</span>}
                      </p>
                    </div>
                    <div>
                      <p className="text-xs text-[color:var(--text-mute)]">Valor líquido</p>
                      <p className="font-semibold tabular-nums text-success">{brl(valorLiq)}</p>
                    </div>
                  </div>
                )}
              </CardContent>
            </Card>

            {/* Vínculo oculto */}
            {data.transaction_id && (
              <input type="hidden" name="transaction_id" value={data.transaction_id} />
            )}

            <div className="flex flex-wrap items-center justify-end gap-3 pt-2">
              {motivoBloqueio && (
                <p id="emitir-bloqueio" className="mr-auto text-xs text-muted-foreground">{motivoBloqueio}</p>
              )}
              <Button type="button" variant="outline" className="max-sm:min-h-11" onClick={() => router.visit('/nfse')}>
                Cancelar
              </Button>
              <Button
                type="submit"
                className="max-sm:min-h-11"
                disabled={processing || !!motivoBloqueio}
                aria-describedby={motivoBloqueio ? 'emitir-bloqueio' : undefined}
              >
                <Send size={15} className="mr-1.5" />
                {processing ? 'Enviando...' : 'Emitir NFSe'}
              </Button>
            </div>
          </form>

          {/* Painel "Venda Vinculada" — só renderiza se veio venda */}
          {venda && (
            <aside className="space-y-3 lg:w-72 lg:shrink-0">
              <div className="rounded-lg border border-[color:var(--border)] bg-[color:var(--panel)] overflow-hidden">
                <div className="flex items-center gap-2 px-4 py-3 border-b border-[color:var(--border)] bg-[color:var(--panel-2)]">
                  <ShoppingCart size={14} className="text-[color:var(--accent)]" />
                  <span className="text-xs font-semibold uppercase tracking-wide text-[color:var(--text-mute)]">
                    Venda vinculada
                  </span>
                </div>
                <div className="p-4 space-y-3 text-sm">

                  <div className="flex items-start gap-2">
                    <User size={13} className="text-[color:var(--text-mute)] mt-0.5 shrink-0" />
                    <div className="min-w-0">
                      <p className="text-xs text-[color:var(--text-mute)]">Cliente</p>
                      <p className="font-medium truncate">{venda.contact_nome || '—'}</p>
                      {venda.contact_cnpj && (
                        <p className="text-xs text-[color:var(--text-mute)]">{venda.contact_cnpj}</p>
                      )}
                      {venda.contact_cpf && (
                        <p className="text-xs text-[color:var(--text-mute)]">{venda.contact_cpf}</p>
                      )}
                    </div>
                  </div>

                  <div className="flex items-start gap-2">
                    <Calendar size={13} className="text-[color:var(--text-mute)] mt-0.5 shrink-0" />
                    <div>
                      <p className="text-xs text-[color:var(--text-mute)]">Nota fiscal / Mês</p>
                      <p className="font-medium">
                        {venda.invoice_no ?? '#' + venda.transaction_id}
                      </p>
                      {venda.transaction_date && (
                        <p className="text-xs text-[color:var(--text-mute)]">{venda.transaction_date}</p>
                      )}
                    </div>
                  </div>

                  <div className="flex items-start gap-2">
                    <DollarSign size={13} className="text-[color:var(--text-mute)] mt-0.5 shrink-0" />
                    <div>
                      <p className="text-xs text-[color:var(--text-mute)]">Total da venda</p>
                      <p className="font-semibold tabular-nums text-[color:var(--accent)]">
                        {brl(venda.final_total)}
                      </p>
                    </div>
                  </div>

                  {servico?.total != null && (
                    <Inline gap={2} align="start">
                      <DollarSign size={13} className="text-[color:var(--text-mute)] mt-0.5 shrink-0" />
                      <div>
                        <p className="text-xs text-[color:var(--text-mute)]">Parte de serviço, que vai na nota</p>
                        <p className="font-semibold tabular-nums">{brl(servico.total)}</p>
                      </div>
                    </Inline>
                  )}

                  <p className="text-xs text-[color:var(--text-mute)] pt-1 border-t border-[color:var(--border)]">
                    Dados pré-preenchidos a partir desta venda. Você pode editar antes de emitir.
                  </p>
                </div>
              </div>
            </aside>
          )}
        </div>
      </NfseMoldura>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
NfseEmitir.layout = (page: ReactNode) => <AppShellV2 title="Emitir NFSe">{page}</AppShellV2>;
