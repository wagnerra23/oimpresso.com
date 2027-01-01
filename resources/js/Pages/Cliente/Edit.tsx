// Cliente/Edit — edição Inertia/React (MWART F3). Espelho do Create.
// PR-A (Onda F): corpo extraído pro _form/ClienteForm (compartilhado).
// Backend: ContactController::edit($id) — Inertia::render dual via config('mwart.cliente_edit.enabled').
// Thread Crm/09: o LeadController::edit() renderiza esta MESMA tela com `destino` +
// `lead_opcoes`. Sem `destino` (o caso do Cliente) nada muda: grava em /contacts/{id}.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, useForm } from '@inertiajs/react';
import { type ReactNode, type FormEvent } from 'react';
import { ChevronLeft } from 'lucide-react';
import { Skeleton } from '@/Components/ui/skeleton';
import { ClienteForm } from './_form/ClienteForm';
import { DadosLeadSection, type DadosLeadValores, type LeadOpcoes } from './_form/DadosLeadSection';
import type { BrasilApiCnpjData } from './_form/DadosFiscaisBRSection';
import type { ClienteFormShared, CustomerGroup } from './_form/cliente-form-types';
import { unmaskDigits } from '@/Lib/format-br';
import { gravarPorCima } from '@/Lib/mesma-versao';

interface ContactInfo {
  id: number;
  type: string;
  contact_type: string | null;
  name: string;
  prefix: string | null;
  first_name: string;
  middle_name: string | null;
  last_name: string | null;
  supplier_business_name: string | null;
  tax_number: string | null;
  mobile: string | null;
  landline: string | null;
  email: string | null;
  address_line_1: string | null;
  neighborhood?: string | null;
  numero?: string | null;
  city: string | null;
  state: string | null;
  country?: string | null;
  zip_code: string | null;
  shipping_address: string | null;
  customer_group_id: number | null;
  credit_limit: string | null;
  cpf_cnpj?: string | null;
  rg?: string | null;
  inscricao_estadual?: string | null;
  inscricao_municipal?: string | null;
  indicador_ie?: number | null;
  nome_fantasia?: string | null;
  consumidor_final?: boolean | null;
  contribuinte?: boolean | null;
  regime?: string | null;
  suframa?: string | null;
  crm_source?: number | null;
  crm_life_stage?: number | null;
  user_id?: number[];
}

interface ClienteEditPageProps {
  /** Impressão do cadastro que abriu; ausente no lead. */
  versao?: string;
  contact: ContactInfo;
  types: Record<string, string>;
  customer_groups: CustomerGroup[];
  opening_balance: string;
  /** Onde gravar e o texto da tela. Ausente = edição de cliente (/contacts/{id}). */
  destino?: {
    url: string;
    voltar_href: string;
    voltar_label: string;
    titulo: string;
    salvar: string;
  };
  /** Opções do formulário de lead (fonte, estágio de vida, atribuído a). Deferida. */
  lead_opcoes?: LeadOpcoes;
}

type ClienteEditFormData = ClienteFormShared & DadosLeadValores;

export default function ClienteEdit(props: ClienteEditPageProps) {
  const c = props.contact;
  // `destino` só vem do LeadController::edit(); a prop `lead_opcoes` é deferida e chega depois.
  const ehLead = props.destino !== undefined;
  const destino = props.destino ?? {
    url: `/contacts/${c.id}`,
    voltar_href: `/contacts/${c.id}`,
    voltar_label: 'Voltar para detalhe',
    titulo: 'Editar cliente',
    salvar: 'Salvar alterações',
  };
  const { data, setData, put, processing, errors, transform } = useForm<ClienteEditFormData>({
    type: c.type ?? 'customer',
    contact_type_radio: c.contact_type ?? 'person',
    first_name: c.first_name ?? c.name ?? '',
    middle_name: c.middle_name ?? '',
    last_name: c.last_name ?? '',
    supplier_business_name: c.supplier_business_name ?? '',
    tax_number: c.tax_number ?? '',
    mobile: c.mobile ?? '',
    landline: c.landline ?? '',
    email: c.email ?? '',
    address_line_1: c.address_line_1 ?? '',
    neighborhood: c.neighborhood ?? '',
    city: c.city ?? '',
    state: c.state ?? '',
    zip_code: c.zip_code ?? '',
    shipping_address: c.shipping_address ?? '',
    customer_group_id: c.customer_group_id ? String(c.customer_group_id) : '',
    opening_balance: props.opening_balance ?? '0',
    credit_limit: c.credit_limit ?? '',
    cpf_cnpj: c.cpf_cnpj ?? '',
    rg: c.rg ?? '',
    inscricao_estadual: c.inscricao_estadual ?? '',
    inscricao_municipal: c.inscricao_municipal ?? '',
    indicador_ie: c.indicador_ie != null ? String(c.indicador_ie) : '',
    nome_fantasia: c.nome_fantasia ?? '',
    consumidor_final: c.consumidor_final === true,
    contribuinte: c.contribuinte !== false, // default true se null/undefined (legacy)
    regime: c.regime ?? '',
    suframa: c.suframa ?? '',
    ...(ehLead
      ? {
          crm_source: c.crm_source ? String(c.crm_source) : '',
          crm_life_stage: c.crm_life_stage ? String(c.crm_life_stage) : '',
          user_id: (c.user_id ?? []).map(String),
        }
      : {}),
  });

  const isJuridica = data.contact_type_radio === 'business';

  // No Edit, preservar o que existe é mais sensível — só sobrescreve com valor da API.
  const handleCnpjLookup = (api: BrasilApiCnpjData) => {
    if (api.razao_social) setData('supplier_business_name', api.razao_social);
    if (api.logradouro) {
      const numero = api.numero ? `, ${api.numero}` : '';
      setData('address_line_1', `${api.logradouro}${numero}`);
    }
    if (api.bairro) setData('neighborhood', api.bairro);
    if (api.municipio) setData('city', api.municipio);
    if (api.uf) setData('state', api.uf);
    if (api.cep) setData('zip_code', api.cep);
  };

  // Lead: o update do Crm grava o documento em `tax_number` (não lê cpf_cnpj).
  const preparar = (porCima: boolean) => transform((payload) => {
    const cpf_cnpj = unmaskDigits(payload.cpf_cnpj);
    // UC-CEDI-06 — cadastro sem a resposta (null) mostra um padrão na tela; salvar sem mexer não pode gravá-lo.
    const semResposta = {
      ...(c.contact_type == null && payload.contact_type_radio === 'person' ? { contact_type_radio: null } : {}),
      ...(c.consumidor_final == null && !payload.consumidor_final ? { consumidor_final: null } : {}),
      ...(c.contribuinte == null && payload.contribuinte ? { contribuinte: null } : {}),
    };
    return ehLead
      ? { ...payload, cpf_cnpj, tax_number: payload.tax_number || cpf_cnpj }
      : { ...payload, cpf_cnpj, ...semResposta, _versao: props.versao, ...(porCima ? { _por_cima: 1 } : {}) };
  });

  const handleSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    preparar(false);
    if (props.destino) {
      put(props.destino.url, { preserveScroll: true });
      return;
    }
    put(`/contacts/${c.id}`, {
      preserveScroll: true,
      onError: (erros) => { if (gravarPorCima(erros)) { preparar(true); put(`/contacts/${c.id}`, { preserveScroll: true }); } },
    });
  };

  return (
    <div className="flex-1 bg-muted/30">
      <div className="border-b border-border bg-background">
        <div className="container mx-auto max-w-5xl px-8 pb-4 pt-6">
          <a
            href={destino.voltar_href}
            className="mb-2 inline-flex items-center text-xs text-muted-foreground transition-colors hover:text-foreground"
          >
            <ChevronLeft size={14} className="mr-1" />
            {destino.voltar_label}
          </a>
          <h1 className="text-2xl font-semibold tracking-tight text-foreground">{destino.titulo}</h1>
          <p className="mt-1 text-sm text-muted-foreground">{c.name}</p>
        </div>
      </div>

      <div className="container mx-auto max-w-5xl px-8 py-5">
        {ehLead && (
          <Deferred data="lead_opcoes" fallback={<Skeleton className="mb-3 h-24 w-full" />}>
            <DadosLeadSection
              valores={data}
              opcoes={props.lead_opcoes}
              erros={errors as Record<string, string | undefined>}
              onChange={(campo, valor) => setData(campo, valor as never)}
            />
          </Deferred>
        )}
        <ClienteForm
          data={data}
          setData={setData}
          errors={errors}
          types={props.types}
          customerGroups={props.customer_groups}
          isJuridica={isJuridica}
          onCnpjLookup={handleCnpjLookup}
          numeroDaCasa={props.contact.numero}
          pais={props.contact.country}
          processing={processing}
          submitLabel={destino.salvar}
          cancelHref={destino.voltar_href}
          onSubmit={handleSubmit}
        />
      </div>
    </div>
  );
}

ClienteEdit.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
