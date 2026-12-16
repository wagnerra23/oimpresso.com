// Configurar/Editar boleto — dados de emissão (banco, agência, carteira) e beneficiário de uma conta.
// POST /financeiro/contas-bancarias/{id} (upsert; validação em UpsertContaBancariaRequest — UC-CTB-02).
//
// Credenciais de API (Inter OAuth2 + mTLS, token Asaas etc.) NÃO moram aqui: vivem em
// /settings/payment-gateways desde 2026-05-19 (PR #1153/#1154 · ADR 0170).
// Lote de QA 2026-12-10: só apresentação, rótulo, erro e estado — o payload enviado e a validação do
// servidor são os mesmos de antes (mesmas chaves e valores iniciais do useForm).

import * as React from 'react';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { Sheet, SheetContent, SheetTitle, SheetDescription } from '@/Components/ui/sheet';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { FieldError, RequiredMark } from '@/Components/ui/field-state';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { toast } from 'sonner';
import { Building2, Landmark } from 'lucide-react';
import { BANCO_NOMES, focoAoFechar } from '../_lib/bancos';
import { Grid, Inline, Stack } from '@/Components/layout';

interface Account {
  id: number;
  name: string;
  account_number: string;
  complemento_id?: number | null;
  banco_codigo: string | null;
  agencia: string | null;
  agencia_dv: string | null;
  conta_dv: string | null;
  carteira: string | null;
  convenio: string | null;
  codigo_cedente: string | null;
  beneficiario_documento: string | null;
  beneficiario_razao_social: string | null;
  beneficiario_logradouro: string | null;
  beneficiario_bairro: string | null;
  beneficiario_cidade: string | null;
  beneficiario_uf: string | null;
  beneficiario_cep: string | null;
  ativo_para_boleto: boolean | null;
  tipo_conta: string | null;
  /** Há credencial ativa em Gateways de pagamento ligada a esta conta. */
  gateway_configurado?: boolean;
}

interface Props {
  account: Account;
  bancosSuportados: string[];
  /** id do botão que abriu o painel — recebe o foco ao fechar. */
  retornoFoco?: string | null;
  onClose: () => void;
}

// Bancos gateway-only (sem agência/carteira/CNAB). Credenciais API
// (Inter / Asaas / C6 etc) vivem em /settings/payment-gateways — esta tela
// cuida só dos dados pra emissão de boleto CNAB direto + beneficiário.
const GATEWAY_ONLY = ['274'];

/** Ordem dos campos na tela: ao voltar erro do servidor, o foco vai ao primeiro com erro. */
const ORDEM_CAMPOS = [
  'banco_codigo', 'carteira', 'agencia', 'agencia_dv', 'conta_dv', 'convenio', 'codigo_cedente',
  'beneficiario_documento', 'beneficiario_razao_social', 'beneficiario_logradouro', 'beneficiario_bairro',
  'beneficiario_cidade', 'beneficiario_uf', 'beneficiario_cep', 'ativo_para_boleto',
] as const;

/** Rótulo + controle + ajuda + erro (role=alert), com aria-invalid/aria-describedby no controle. */
function Campo({ id, rotulo, obrigatorio, ajuda, erro, className, children }: {
  id: string;
  rotulo: string;
  obrigatorio?: boolean;
  ajuda?: string;
  erro?: string;
  className?: string;
  children: React.ReactElement<Record<string, unknown>>;
}) {
  const descr = [ajuda && `${id}-ajuda`, erro && `${id}-erro`].filter(Boolean).join(' ') || undefined;
  const controle = React.cloneElement(children, {
    id,
    'aria-describedby': descr,
    ...(obrigatorio ? { 'aria-required': true } : {}),
    ...(erro ? { 'aria-invalid': true } : {}),
  });
  return (
    <div className={className}>
      <Label htmlFor={id} className="mb-1.5">
        {rotulo}{obrigatorio && <RequiredMark />}
      </Label>
      {controle}
      {ajuda && <p id={`${id}-ajuda`} className="text-xs text-muted-foreground mt-1.5 leading-relaxed">{ajuda}</p>}
      <FieldError id={`${id}-erro`}>{erro}</FieldError>
    </div>
  );
}

// Cabeçalho de seção do form — ícone lucide + título + complemento.
function SectionHeader({ id, icon: Icon, title, eyebrow }: {
  id: string;
  icon: React.ComponentType<{ className?: string }>;
  title: string;
  eyebrow?: string;
}) {
  return (
    <Inline gap={2}>
      <Icon className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
      <h3 id={id} className="text-sm font-semibold tracking-tight m-0">{title}</h3>
      {eyebrow && <span className="text-xs text-muted-foreground">· {eyebrow}</span>}
    </Inline>
  );
}

export function ConfigurarBoletoSheet({ account, bancosSuportados, retornoFoco, onClose }: Props) {
  const form = useForm({
    banco_codigo: account.banco_codigo ?? '',
    agencia: account.agencia ?? '',
    agencia_dv: account.agencia_dv ?? '',
    conta_dv: account.conta_dv ?? '',
    carteira: account.carteira ?? '',
    convenio: account.convenio ?? '',
    codigo_cedente: account.codigo_cedente ?? '',
    variacao_carteira: '',
    beneficiario_documento: account.beneficiario_documento ?? '',
    beneficiario_razao_social: account.beneficiario_razao_social ?? '',
    beneficiario_logradouro: account.beneficiario_logradouro ?? '',
    beneficiario_bairro: account.beneficiario_bairro ?? '',
    beneficiario_cidade: account.beneficiario_cidade ?? '',
    beneficiario_uf: account.beneficiario_uf ?? 'SP',
    beneficiario_cep: account.beneficiario_cep ?? '',
    ativo_para_boleto: account.ativo_para_boleto ?? true,
    metadata: {} as Record<string, string>,
  });

  const erros = form.errors as Record<string, string | undefined>;
  const isGatewayOnly = GATEWAY_ONLY.includes(form.data.banco_codigo);
  const editando = !!account.complemento_id;
  const titulo = editando ? 'Editar boleto' : 'Configurar boleto';

  const submit = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/financeiro/contas-bancarias/${account.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        toast.success(`Dados de boleto de "${account.name}" salvos.`);
        onClose();
      },
      onError: (e: Record<string, string>) => {
        const n = Object.keys(e).length;
        toast.error(n === 1 ? 'Os dados de boleto não foram salvos: confira o campo marcado.' : `Os dados de boleto não foram salvos: confira os ${n} campos marcados.`);
        const primeiro = ORDEM_CAMPOS.find((c) => e[c]);
        if (primeiro) document.getElementById(primeiro)?.focus();
      },
    });
  };

  const texto = (campo: keyof typeof form.data) => ({
    value: form.data[campo] as string,
    onChange: (e: React.ChangeEvent<HTMLInputElement>) => form.setData(campo, e.target.value as never),
    autoComplete: 'off',
  });

  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="w-full sm:max-w-3xl gap-0 p-0" onCloseAutoFocus={focoAoFechar(retornoFoco)}>
        <Stack asChild gap={0} className="h-full min-h-0">
        <form onSubmit={submit} noValidate aria-busy={form.processing || undefined}>
          <header className="px-6 py-4 pr-12 border-b">
            <SheetTitle>{titulo}</SheetTitle>
            <SheetDescription>
              {[account.name?.trim(), account.account_number?.trim() && `Conta ${account.account_number}`]
                .filter(Boolean)
                .join(' · ') || 'Preencha os dados para emitir boleto desta conta.'}
            </SheetDescription>
          </header>

          <div className="flex-1 min-h-0 overflow-y-auto px-6 py-5 space-y-5">
            {/* A emissão lê a credencial de Gateways de pagamento (CnabBoletoAdapter::assertCredential),
                não os campos deste painel: o aviso diz onde o boleto é configurado de verdade. */}
            <div role="note" className="rounded-lg border border-warning/40 bg-warning-soft p-4 text-sm leading-relaxed">
              <p className="m-0">
                {account.gateway_configurado
                  ? <>Esta conta já está <strong>ligada a um banco</strong> em Gateways de pagamento.</>
                  : <>Esta conta ainda <strong>não está ligada a nenhum banco</strong> em Gateways de pagamento — sem isso o boleto não sai.</>}
              </p>
              <p className="m-0 mt-1.5 text-muted-foreground">
                O boleto é emitido com os dados de lá (agência, carteira, convênio e beneficiário). Os dados abaixo
                ficam guardados com a conta, e a chave no fim decide se esta conta emite boleto.
              </p>
              <a href="/settings/payment-gateways" className="mt-2 inline-block font-semibold underline underline-offset-2">
                {account.gateway_configurado ? 'Conferir em Gateways de pagamento' : 'Configurar em Gateways de pagamento'}
              </a>
            </div>

            {/* Conta bancária */}
            <section className="space-y-4" aria-labelledby="boleto-sec-conta">
              <SectionHeader id="boleto-sec-conta" icon={Landmark} title="Conta bancária" eyebrow="dados para emissão" />

              <Grid cols={1} gap={4} className="sm:grid-cols-2">
                <div>
                  <Label htmlFor="banco_codigo" className="mb-1.5">
                    Banco<RequiredMark />
                  </Label>
                  <Select value={form.data.banco_codigo} onValueChange={(v) => form.setData('banco_codigo', v)}>
                    <SelectTrigger id="banco_codigo" aria-required="true"
                      aria-invalid={erros.banco_codigo ? true : undefined}
                      aria-describedby={erros.banco_codigo ? 'banco_codigo-erro' : undefined}>
                      <SelectValue placeholder="Escolha o banco" />
                    </SelectTrigger>
                    <SelectContent>
                      {bancosSuportados.map((codigo) => (
                        <SelectItem key={codigo} value={codigo}>
                          {codigo} — {BANCO_NOMES[codigo] ?? codigo}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <FieldError id="banco_codigo-erro">{erros.banco_codigo}</FieldError>
                </div>
                {!isGatewayOnly && (
                  <Campo id="carteira" rotulo="Carteira" obrigatorio erro={erros.carteira}>
                    <Input {...texto('carteira')} />
                  </Campo>
                )}
              </Grid>

              {isGatewayOnly ? (
                <p className="text-xs text-muted-foreground leading-relaxed m-0" role="note">
                  Conta virtual: não usa agência, carteira nem convênio. A emissão sai pela credencial cadastrada em{' '}
                  <a href="/settings/payment-gateways" className="underline underline-offset-2">Gateways de Pagamento</a>.
                </p>
              ) : (
                <>
                  <Grid cols={1} gap={4} className="sm:grid-cols-3">
                    <Campo id="agencia" rotulo="Agência" obrigatorio erro={erros.agencia}>
                      <Input inputMode="numeric" {...texto('agencia')} />
                    </Campo>
                    <Campo id="agencia_dv" rotulo="Dígito da agência" erro={erros.agencia_dv}>
                      <Input inputMode="numeric" maxLength={2} {...texto('agencia_dv')} />
                    </Campo>
                    <Campo id="conta_dv" rotulo="Dígito da conta" erro={erros.conta_dv}>
                      <Input inputMode="numeric" maxLength={2} {...texto('conta_dv')} />
                    </Campo>
                  </Grid>

                  <Grid cols={1} gap={4} className="sm:grid-cols-2">
                    <Campo id="convenio" rotulo="Convênio" ajuda="Banco do Brasil, Sicoob e Caixa pedem; os outros bancos não." erro={erros.convenio}>
                      <Input {...texto('convenio')} />
                    </Campo>
                    <Campo id="codigo_cedente" rotulo="Código do cedente" erro={erros.codigo_cedente}>
                      <Input {...texto('codigo_cedente')} />
                    </Campo>
                  </Grid>
                </>
              )}
            </section>

            {/* Beneficiário */}
            <section className="border-t pt-5 space-y-4" aria-labelledby="boleto-sec-benef">
              <SectionHeader id="boleto-sec-benef" icon={Building2} title="Beneficiário" eyebrow="empresa que emite o boleto" />

              <Grid cols={1} gap={4} className="sm:grid-cols-2">
                <Campo id="beneficiario_documento" rotulo="CNPJ" obrigatorio erro={erros.beneficiario_documento}>
                  <Input placeholder="CNPJ do beneficiário" inputMode="numeric" {...texto('beneficiario_documento')} />
                </Campo>
                <Campo id="beneficiario_razao_social" rotulo="Razão social" obrigatorio erro={erros.beneficiario_razao_social}>
                  <Input {...texto('beneficiario_razao_social')} />
                </Campo>
              </Grid>

              <Campo id="beneficiario_logradouro" rotulo="Endereço (rua e número)" erro={erros.beneficiario_logradouro}>
                <Input {...texto('beneficiario_logradouro')} />
              </Campo>

              <Grid cols={2} gap={4} className="sm:grid-cols-12">
                <Campo id="beneficiario_bairro" rotulo="Bairro" erro={erros.beneficiario_bairro} className="col-span-2 sm:col-span-5">
                  <Input {...texto('beneficiario_bairro')} />
                </Campo>
                <Campo id="beneficiario_cidade" rotulo="Cidade" erro={erros.beneficiario_cidade} className="col-span-2 sm:col-span-4">
                  <Input {...texto('beneficiario_cidade')} />
                </Campo>
                <Campo id="beneficiario_uf" rotulo="UF" erro={erros.beneficiario_uf} className="col-span-1 sm:col-span-1">
                  <Input
                    maxLength={2}
                    className="text-center uppercase"
                    value={form.data.beneficiario_uf}
                    autoComplete="off"
                    onChange={(e) => form.setData('beneficiario_uf', e.target.value.toUpperCase())}
                  />
                </Campo>
                <Campo id="beneficiario_cep" rotulo="CEP" erro={erros.beneficiario_cep} className="col-span-1 sm:col-span-2">
                  <Input placeholder="00000-000" inputMode="numeric" {...texto('beneficiario_cep')} />
                </Campo>
              </Grid>
            </section>

            {/* Ativo para emissão */}
            <div className="border-t pt-5">
              <Inline align="start" gap={3} className="rounded-lg bg-muted/40 p-4">
                <Switch
                  id="ativo_para_boleto"
                  checked={!!form.data.ativo_para_boleto}
                  onCheckedChange={(c) => form.setData('ativo_para_boleto', c)}
                  aria-describedby="ativo_para_boleto-ajuda"
                  className="mt-0.5"
                />
                <div className="flex-1">
                  <Label htmlFor="ativo_para_boleto" className="cursor-pointer text-sm font-medium">
                    Emitir boleto por esta conta
                  </Label>
                  <p id="ativo_para_boleto-ajuda" className="text-xs text-muted-foreground mt-0.5 leading-relaxed m-0">
                    Desligado, a conta para de emitir boleto novo e os dados acima ficam guardados.
                  </p>
                  <FieldError id="ativo_para_boleto-erro">{erros.ativo_para_boleto}</FieldError>
                </div>
              </Inline>
            </div>
          </div>

          <Inline justify="end" gap={3} className="px-6 py-3 border-t bg-background">
            <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>
              Cancelar
            </Button>
            <Button type="submit" disabled={form.processing}>
              {form.processing ? 'Salvando…' : 'Salvar dados de boleto'}
            </Button>
          </Inline>
        </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
