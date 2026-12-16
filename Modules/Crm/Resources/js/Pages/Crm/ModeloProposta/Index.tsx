// @memcofre
//   tela: /crm/proposal-template
//   module: Crm
//   stories: Modelo de proposta (ProposalTemplateController@index · Blade → Inertia, Onda 1)
//   permissao: crm_module (assinatura); Editar/Adicionar exigem crm.add_proposal_template;
//              Exibir/Mandar exigem crm.access_proposal
//
// O modelo único de proposta da empresa. Charter: ./Index.charter.md · Casos: ./Index.casos.md
// RUNBOOK: memory/requisitos/Crm/RUNBOOK-modelo-proposta.md
// Âncora de design: prototipo-ui/cowork/Wagner/crm-blade-telas.jsx → Modelo()
//
// Atrás da flag useV2CrmModeloProposta (default ligado, decisão [F] 2026-11-27). Editar abre uma gaveta
// que lê e grava por JSON (onda F-backend, UC-CRMMOD-07); Exibir, Mandar, Adicionar e o editor completo
// (anexos) seguem nas telas Blade do mesmo controller. `?classico=1` devolve a Blade desta tela.
//
// Onda F de usabilidade (2026-12-14): cartão e corpo do CRM, "Cópia" e "Cópia oculta" no lugar de
// Cc/Bcc, "Exibir" e "Mandar" com o rótulo do protótipo (`Modelo()`) e o destino dito no title, estado vazio que
// explica para que serve o modelo e põe "Adicionar modelo" em destaque, e o caminho para quem não
// pode criar.

import AppShellV2 from '@/Layouts/AppShellV2';
import { useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { Eye, FileText, Pencil, Plus, Send } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CRM_BOTAO, CrmCartao } from '../_components/CrmBlocos';
import CrmModeloGaveta from './_components/CrmModeloGaveta';

const EDITAR = '/crm/edit-proposal-template';
const EXIBIR = '/crm/view-proposal-template';
const MANDAR = '/crm/send-proposal';
const ADICIONAR = '/crm/proposal-template/create';

interface Modelo {
  assunto: string;
  cc: string | null;
  bcc: string | null;
  corpo: string;
  atualizado_em: string | null;
  anexos: { nome: string; url: string }[];
}
interface Props {
  modelo: Modelo | null;
  pode_editar: boolean;
  pode_mandar: boolean;
}

export default function ModeloPropostaIndex({ modelo, pode_editar, pode_mandar }: Props) {
  const [editando, setEditando] = useState(false);
  const [aviso, setAviso] = useState<string | null>(null);
  // Ações no rodapé do cartão, à direita, como no protótipo (`Modelo()` do crm-blade-telas.jsx).
  const acoes = modelo && (pode_editar || pode_mandar) ? (
    <div className="mt-3.5 flex flex-wrap justify-end gap-2">
      {pode_editar ? <Button variant="outline" size="sm" className={CRM_BOTAO} title="Editar o modelo de proposta" onClick={() => { setAviso(null); setEditando(true); }}><Pencil /> Editar</Button> : null}
      {pode_mandar ? <Button asChild variant="outline" size="sm" className={CRM_BOTAO}><a href={EXIBIR} title="Ver como a proposta chega ao contato"><Eye /> Exibir</a></Button> : null}
      {pode_mandar ? <Button asChild size="sm" className={CRM_BOTAO}><a href={MANDAR} title="Mandar uma proposta a partir deste modelo"><Send /> Mandar</a></Button> : null}
    </div>
  ) : null;

  return (
    <div className="flex flex-col">
      <CrmCabecalho aba="Modelo de proposta" />

      {/* Corpo = `.pb-body` do protótipo, o mesmo de Leads e Acompanhamentos. */}
      <div className="flex flex-col gap-3.5 px-6 pt-4 pb-7" data-contract="crm-corpo">
        <Alert>
          <AlertTitle>Um modelo por empresa</AlertTitle>
          <AlertDescription>O módulo aceita um único modelo de proposta. É ele que alimenta o envio em “Propostas”.</AlertDescription>
        </Alert>

        <CrmCartao
          data-contract="crm-modelo"
          titulo="Modelo de proposta"
          nota={modelo?.atualizado_em ? `atualizado em ${modelo.atualizado_em}` : null}
        >
          {modelo ? (
            <div className="flex flex-col gap-4">
              <dl className="m-0 grid grid-cols-1 gap-4 text-sm md:grid-cols-2">
                <div>
                  <dt className="mb-1 text-xs font-semibold text-muted-foreground">Assunto</dt>
                  <dd className="m-0">{modelo.assunto || '—'}</dd>
                </div>
                <div>
                  <dt className="mb-1 text-xs font-semibold text-muted-foreground">Anexos</dt>
                  <dd className="m-0">
                    {modelo.anexos.length ? (
                      <ul className="m-0 flex list-none flex-wrap gap-2 p-0">
                        {modelo.anexos.map((a) => (
                          <li key={a.url}>
                            <a className="rounded-sm border px-2 py-0.5 text-xs underline-offset-2 hover:underline" href={a.url} target="_blank" rel="noreferrer">{a.nome}</a>
                          </li>
                        ))}
                      </ul>
                    ) : <span className="text-muted-foreground">Sem anexos</span>}
                  </dd>
                </div>
                <div>
                  <dt className="mb-1 text-xs font-semibold text-muted-foreground">Cópia</dt>
                  <dd className="m-0">{modelo.cc || '—'}</dd>
                </div>
                <div>
                  <dt className="mb-1 text-xs font-semibold text-muted-foreground">Cópia oculta</dt>
                  <dd className="m-0">{modelo.bcc || '—'}</dd>
                </div>
              </dl>
              <section className="flex flex-col gap-1">
                <h4 className="m-0 text-xs font-semibold text-muted-foreground">Corpo da proposta</h4>
                <p className="m-0 whitespace-pre-line text-sm">{modelo.corpo || '—'}</p>
              </section>
              {aviso ? <p role="status" className="m-0 text-xs text-success">{aviso}</p> : null}
              {acoes}
            </div>
          ) : (
            <div className="flex flex-col items-center gap-3 py-8 text-center" data-slot="crm-modelo-vazio">
              <FileText className="size-8 text-muted-foreground" aria-hidden />
              <div className="flex max-w-md flex-col gap-1">
                <p className="m-0 text-sm font-semibold">Nenhum modelo de proposta cadastrado.</p>
                <p className="m-0 text-sm text-muted-foreground">
                  O modelo guarda o assunto, o texto e os anexos que vão em toda proposta enviada pelo CRM.
                  Sem ele, “Propostas” não consegue enviar.
                </p>
              </div>
              {pode_editar ? (
                <Button asChild size="sm"><a href={ADICIONAR}><Plus /> Adicionar modelo</a></Button>
              ) : (
                <p className="m-0 text-xs text-muted-foreground">Peça a quem administra o CRM para cadastrar o modelo.</p>
              )}
            </div>
          )}
        </CrmCartao>
      </div>

      {editando ? (
        <CrmModeloGaveta
          editorCompleto={EDITAR}
          onFechar={() => setEditando(false)}
          onSalvo={(msg) => { setEditando(false); setAviso(msg); router.reload({ only: ['modelo'] }); }}
        />
      ) : null}
    </div>
  );
}

ModeloPropostaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
