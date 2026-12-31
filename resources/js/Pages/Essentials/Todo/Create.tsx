// @docvault
//   tela: /essentials/todo/create
//   module: Essentials
//   status: implementada
//   stories: US-ESSE-001
//   rules: R-ESSE-001
//   tests: Modules/Essentials/Tests/Feature/TodoCreateTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, useForm } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Skeleton } from '@/Components/ui/skeleton';
import EssentialsFalhaDeCarga from '../_components/EssentialsFalhaDeCarga';
import OsDaTarefa, { type OsLigada } from '../_components/OsDaTarefa';
import TodoFormulario, { type CamposTodo, type OpcaoTodo } from '../_components/TodoFormulario';
import { hojeLocal } from '@/Lib/datetime-br';

interface UserOption { id: number; label: string; }

interface Props {
  users: UserOption[];
  ordens?: OsLigada[];
  statuses: OpcaoTodo[];
  priorities: OpcaoTodo[];
  can: { add: boolean; edit: boolean; delete: boolean; assign: boolean };
}

export default function TodoCreate({ users, ordens, statuses, priorities, can }: Props) {
  const form = useForm<CamposTodo>({
    task: '',
    users: [],
    priority: '',
    status: 'new',
    date: hojeLocal(),
    end_date: '',
    estimated_hours: '',
    description: '',
    os_tipo: null,
    os_id: null,
  });
  const [os, setOs] = useState<OsLigada | null>(null);

  const escolherOs = (nova: OsLigada | null) => {
    setOs(nova);
    form.setData('os_tipo', nova?.tipo ?? null);
    form.setData('os_id', nova?.id ?? null);
  };

  return (
    <TodoFormulario
      form={form}
      titulo="Nova tarefa"
      subtitulo="Depois de criar, você adiciona comentários e anexos no detalhe da tarefa"
      voltarHref="/essentials/todo"
      usuarios={users}
      podeAtribuir={can.assign}
      statuses={statuses}
      prioridades={priorities}
      campoOs={
        <EssentialsFalhaDeCarga titulo="Não foi possível carregar as Ordens de Serviço." data="ordens" fallback={<Skeleton className="h-10 w-full" />}>
          <Deferred data="ordens" fallback={<Skeleton className="h-10 w-full" />}>
            <OsDaTarefa
              ordens={ordens ?? []}
              escolhida={os}
              onChange={escolherOs}
              erro={form.errors.os_id ?? form.errors.os_tipo}
            />
          </Deferred>
        </EssentialsFalhaDeCarga>
      }
      autoFocus
      textoSalvar="Criar tarefa"
      enviar={() =>
        form.post('/essentials/todo', {
          onSuccess: () => toast.success('Tarefa criada.'),
          onError: () => toast.error('Não foi possível criar. Corrija os campos destacados.'),
        })
      }
    />
  );
}

TodoCreate.layout = (page: ReactNode) => (
  <AppShellV2 title="Nova tarefa" breadcrumbItems={[
    { label: 'Essentials' },
    { label: 'Tarefas', href: '/essentials/todo' },
    { label: 'Nova' },
  ]}>
    {page}
  </AppShellV2>
);
