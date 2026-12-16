// @docvault
//   tela: /essentials/knowledge-base/edit
//   module: Essentials
//   status: implementada
//   rules: R-ESSE-001
//   tests: Modules/Essentials/Tests/Feature/KnowledgeEditTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, useForm } from '@inertiajs/react';
import { type ReactNode } from 'react';
import { toast } from 'sonner';
import KbFormulario, { type CamposKb } from '../_components/KbFormulario';
import { type TipoKb, rotuloTipoKb } from '../_components/kb';

interface UserOption { id: number; label: string; }

interface Kb {
  id: number;
  title: string;
  content: string | null;
  kb_type: TipoKb;
  parent_id: number | null;
  share_with: string | null;
  assigned_user_ids: number[];
}

interface Props {
  kb: Kb;
  users: UserOption[];
}

export default function KnowledgeEdit({ kb, users }: Props) {
  const rotulo = rotuloTipoKb(kb.kb_type);
  const form = useForm<CamposKb>({
    title: kb.title,
    content: kb.content ?? '',
    share_with: kb.share_with ?? 'public',
    user_ids: kb.assigned_user_ids,
  });

  return (
    <>
      <Head title={`Editar ${rotulo.toLowerCase()}`} />
      <KbFormulario
        form={form}
        tipo={kb.kb_type}
        titulo={`Editar ${rotulo.toLowerCase()}`}
        subtitulo={kb.title}
        voltarHref={`/essentials/knowledge-base/${kb.id}`}
        usuarios={users}
        textoSalvar="Salvar alterações"
        enviar={() =>
          form.put(`/essentials/knowledge-base/${kb.id}`, {
            onSuccess: () => toast.success(`${rotulo} ${kb.kb_type === 'section' ? 'atualizada' : 'atualizado'}.`),
            onError: () => toast.error('Não foi possível salvar. Corrija os campos destacados.'),
          })
        }
      />
    </>
  );
}

KnowledgeEdit.layout = (page: ReactNode) => (
  <AppShellV2 breadcrumbItems={[
    { label: 'Essentials' },
    { label: 'Base de conhecimento', href: '/essentials/knowledge-base' },
    { label: 'Editar' },
  ]}>
    {page}
  </AppShellV2>
);
