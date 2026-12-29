// @docvault
//   tela: /essentials/todo/create
//   module: Essentials
//   status: implementada
//   stories: US-ESSE-001
//   rules: R-ESSE-001
//   tests: Modules/Essentials/Tests/Feature/TodoCreateTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { useForm } from '@inertiajs/react';
import { type ReactNode } from 'react';
import { toast } from 'sonner';
import TodoFormulario, { type CamposTodo, type OpcaoTodo } from '../_components/TodoFormulario';
import { hojeLocal } from '@/Lib/datetime-br';

interface UserOption { id: number; label: string; }

interface Props {
  users: UserOption[];
  statuses: OpcaoTodo[];
  priorities: OpcaoTodo[];
  can: { add: boolean; edit: boolean; delete: boolean; assign: boolean };
}

export default function TodoCreate({ users, statuses, priorities, can }: Props) {
  const form = useForm<CamposTodo>({
    task: '',
    users: [],
    priority: '',
    status: 'new',
    date: hojeLocal(),
    end_date: '',
    estimated_hours: '',
    description: '',
  });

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
