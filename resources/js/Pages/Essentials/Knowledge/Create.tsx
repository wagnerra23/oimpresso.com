// @docvault
//   tela: /essentials/knowledge-base/create
//   module: Essentials
//   status: implementada
//   rules: R-ESSE-001
//   tests: Modules/Essentials/Tests/Feature/KnowledgeCreateTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, useForm } from '@inertiajs/react';
import { type ReactNode } from 'react';
import { toast } from 'sonner';
import KbFormulario, { type CamposKb } from '../_components/KbFormulario';
import { type TipoKb, rotuloTipoKb } from '../_components/kb';

interface UserOption { id: number; label: string; }

interface Parent {
  id: number;
  title: string;
  kb_type: string;
}

interface Props {
  parent: Parent | null;
  users: UserOption[];
}

type FormData = CamposKb & {
  kb_type: TipoKb;
  parent_id: number | null;
};

const nextTypeFor = (parentType: string | null): TipoKb => {
  if (!parentType) return 'knowledge_base';
  if (parentType === 'knowledge_base') return 'section';
  return 'article';
};

export default function KnowledgeCreate({ parent, users }: Props) {
  const kbType = nextTypeFor(parent?.kb_type ?? null);
  const rotulo = rotuloTipoKb(kbType);
  const genero = kbType === 'section' ? 'Nova' : 'Novo';

  const form = useForm<FormData>({
    title: '',
    content: '',
    kb_type: kbType,
    parent_id: parent?.id ?? null,
    share_with: 'public',
    user_ids: [],
  });

  const backHref = parent
    ? `/essentials/knowledge-base/${parent.id}`
    : '/essentials/knowledge-base';

  return (
    <>
      <Head title={`${genero} ${rotulo.toLowerCase()}`} />
      <KbFormulario
        form={form}
        tipo={kbType}
        titulo={`${genero} ${rotulo.toLowerCase()}`}
        subtitulo={parent ? <>Dentro de <strong>{parent.title}</strong></> : 'Um livro agrupa seções e artigos da base de conhecimento'}
        voltarHref={backHref}
        usuarios={users}
        autoFocus
        textoSalvar={`Criar ${rotulo.toLowerCase()}`}
        enviar={() =>
          form.post('/essentials/knowledge-base', {
            onSuccess: () => toast.success(`${rotulo} ${kbType === 'section' ? 'criada' : 'criado'}.`),
            onError: () => toast.error('Não foi possível salvar. Corrija os campos destacados.'),
          })
        }
      />
    </>
  );
}

KnowledgeCreate.layout = (page: ReactNode) => (
  <AppShellV2 breadcrumbItems={[
    { label: 'Essentials' },
    { label: 'Base de conhecimento', href: '/essentials/knowledge-base' },
    { label: 'Novo' },
  ]}>
    {page}
  </AppShellV2>
);
