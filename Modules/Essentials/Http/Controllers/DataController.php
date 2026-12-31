<?php

namespace Modules\Essentials\Http\Controllers;

use App\BusinessLocation;
use App\Category;
use App\User;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Menu;
use Modules\Essentials\Entities\DocumentShare;
use Modules\Essentials\Entities\EssentialsAllowanceAndDeduction;
use Modules\Essentials\Entities\EssentialsHoliday;
use Modules\Essentials\Entities\EssentialsLeave;
use Modules\Essentials\Entities\EssentialsTodoComment;
use Modules\Essentials\Entities\EssentialsUserAllowancesAndDeduction;
use Modules\Essentials\Entities\Reminder;
use Modules\Essentials\Entities\ToDo;

class DataController extends Controller
{
    /**
     * Parses notification message from database.
     *
     * @return array
     */
    public function parse_notification($notification)
    {
        $notification_data = [];
        if ($notification->type ==
            'Modules\Essentials\Notifications\DocumentShareNotification') {
            $notifiction_data = DocumentShare::documentShareNotificationData($notification->data);
            $notification_data = [
                'msg' => $notifiction_data['msg'],
                'icon_class' => $notifiction_data['icon'],
                'link' => $notifiction_data['link'],
                'read_at' => $notification->read_at,
                'created_at' => $notification->created_at->diffForHumans(),
            ];
        } elseif ($notification->type ==
            'Modules\Essentials\Notifications\NewMessageNotification') {
            $data = $notification->data;
            $msg = __('essentials::lang.new_message_notification', ['sender' => $data['from']]);

            $notification_data = [
                'msg' => $msg,
                'icon_class' => 'fas fa-envelope bg-green',
                'link' => action([\Modules\Essentials\Http\Controllers\EssentialsMessageController::class, 'index']),
                'read_at' => $notification->read_at,
                'created_at' => $notification->created_at->diffForHumans(),
            ];
        } elseif ($notification->type ==
            'Modules\Essentials\Notifications\NewLeaveNotification') {
            $data = $notification->data;

            $employee = User::find($data['applied_by']);

            if (! empty($employee)) {
                $msg = __('essentials::lang.new_leave_notification', ['employee' => $employee->user_full_name, 'ref_no' => $data['ref_no']]);

                $notification_data = [
                    'msg' => $msg,
                    'icon_class' => 'fas fa-user-times bg-green',
                    'link' => action([\Modules\Essentials\Http\Controllers\EssentialsLeaveController::class, 'index']),
                    'read_at' => $notification->read_at,
                    'created_at' => $notification->created_at->diffForHumans(),
                ];
            }
        } elseif ($notification->type ==
            'Modules\Essentials\Notifications\LeaveStatusNotification') {
            $data = $notification->data;

            $admin = User::find($data['changed_by']);

            if (! empty($admin)) {
                $msg = __('essentials::lang.status_change_notification', ['status' => $data['status'], 'ref_no' => $data['ref_no'], 'admin' => $admin->user_full_name]);

                $notification_data = [
                    'msg' => $msg,
                    'icon_class' => 'fas fa-user-times bg-green',
                    'link' => action([\Modules\Essentials\Http\Controllers\EssentialsLeaveController::class, 'index']),
                    'read_at' => $notification->read_at,
                    'created_at' => $notification->created_at->diffForHumans(),
                ];
            }
        } elseif ($notification->type ==
            'Modules\Essentials\Notifications\PayrollNotification') {
            $data = $notification->data;

            $month = \Carbon::createFromFormat('m', $data['month'])->format('F');

            $msg = '';

            $created_by = User::find($data['created_by']);

            if (! empty($created_by)) {
                if ($data['action'] == 'created') {
                    $msg = __('essentials::lang.payroll_added_notification', ['month_year' => $month.'/'.$data['year'], 'ref_no' => $data['ref_no'], 'created_by' => $created_by->user_full_name]);
                } elseif ($data['action'] == 'updated') {
                    $msg = __('essentials::lang.payroll_updated_notification', ['month_year' => $month.'/'.$data['year'], 'ref_no' => $data['ref_no'], 'created_by' => $created_by->user_full_name]);
                }

                $notification_data = [
                    'msg' => $msg,
                    'icon_class' => 'fas fa-money-bill-alt bg-green',
                    'link' => action([\Modules\Essentials\Http\Controllers\PayrollController::class, 'index']),
                    'read_at' => $notification->read_at,
                    'created_at' => $notification->created_at->diffForHumans(),
                ];
            }
        } elseif ($notification->type ==
            'Modules\Essentials\Notifications\NewTaskNotification') {
            $data = $notification->data;

            $assigned_by = User::find($data['assigned_by']);

            if (! empty($assigned_by)) {
                $msg = __('essentials::lang.new_task_notification', ['assigned_by' => $assigned_by->user_full_name, 'task_id' => $data['task_id']]);

                $notification_data = [
                    'msg' => $msg,
                    'icon_class' => 'ion ion-clipboard bg-green',
                    'link' => action([\Modules\Essentials\Http\Controllers\ToDoController::class, 'show'], $data['id']),
                    'read_at' => $notification->read_at,
                    'created_at' => $notification->created_at->diffForHumans(),
                ];
            }
        } elseif ($notification->type ==
            'Modules\Essentials\Notifications\NewTaskCommentNotification') {
            $data = $notification->data;

            $comment = EssentialsTodoComment::with(['task', 'added_by'])->find($data['comment_id']);
            if (! empty($comment) && $comment->task) {
                $msg = __('essentials::lang.new_task_comment_notification', ['added_by' => $comment->added_by->user_full_name, 'task_id' => $comment->task->task_id]);

                $notification_data = [
                    'msg' => $msg,
                    'icon_class' => 'fas fa-envelope bg-green',
                    'link' => action([\Modules\Essentials\Http\Controllers\ToDoController::class, 'show'], $comment->task->id),
                    'read_at' => $notification->read_at,
                    'created_at' => $notification->created_at->diffForHumans(),
                ];
            }
        } elseif ($notification->type ==
            'Modules\Essentials\Notifications\NewTaskDocumentNotification') {
            $data = $notification->data;

            $uploaded_by = User::find($data['uploaded_by']);

            if (! empty($uploaded_by)) {
                $msg = __('essentials::lang.new_task_document_notification', ['uploaded_by' => $uploaded_by->user_full_name, 'task_id' => $data['task_id']]);

                $notification_data = [
                    'msg' => $msg,
                    'icon_class' => 'fas fa-file bg-green',
                    'link' => action([\Modules\Essentials\Http\Controllers\ToDoController::class, 'show'], $data['id']),
                    'read_at' => $notification->read_at,
                    'created_at' => $notification->created_at->diffForHumans(),
                ];
            }
        }

        return $notification_data;
    }

    /**
     * Defines user permissions for the module.
     *
     * @return array
     */
    public function user_permissions()
    {
        return [
            [
                'value' => 'essentials.crud_leave_type',
                'label' => __('essentials::lang.crud_leave_type'),
                'default' => false,
            ],
            [
                'value' => 'essentials.crud_all_leave',
                'label' => __('essentials::lang.crud_all_leave'),
                'default' => false,
                'is_radio' => true,
                'radio_input_name' => 'leave_crud',
            ],
            [
                'value' => 'essentials.crud_own_leave',
                'label' => __('essentials::lang.crud_own_leave'),
                'default' => false,
                'is_radio' => true,
                'radio_input_name' => 'leave_crud',
            ],
            [
                'value' => 'essentials.approve_leave',
                'label' => __('essentials::lang.approve_leave'),
                'default' => false,
            ],
            [
                'value' => 'essentials.crud_all_attendance',
                'label' => __('essentials::lang.crud_all_attendance'),
                'default' => false,
                'is_radio' => true,
                'radio_input_name' => 'attendance_crud',
            ],
            [
                'value' => 'essentials.view_own_attendance',
                'label' => __('essentials::lang.view_own_attendance'),
                'default' => false,
                'is_radio' => true,
                'radio_input_name' => 'attendance_crud',
            ],
            [
                'value' => 'essentials.allow_users_for_attendance_from_web',
                'label' => __('essentials::lang.allow_users_for_attendance_from_web'),
                'default' => false,
            ],
            [
                'value' => 'essentials.allow_users_for_attendance_from_api',
                'label' => __('essentials::lang.allow_users_for_attendance_from_api'),
                'default' => false,
            ],
            [
                'value' => 'essentials.view_allowance_and_deduction',
                'label' => __('essentials::lang.view_pay_component'),
                'default' => false,
            ],
            [
                'value' => 'essentials.add_allowance_and_deduction',
                'label' => __('essentials::lang.add_pay_component'),
                'default' => false,
            ],
            [
                'value' => 'essentials.crud_department',
                'label' => __('essentials::lang.crud_department'),
                'default' => false,
            ],
            [
                'value' => 'essentials.crud_designation',
                'label' => __('essentials::lang.crud_designation'),
                'default' => false,
            ],

            [
                'value' => 'essentials.view_all_payroll',
                'label' => __('essentials::lang.view_all_payroll'),
                'default' => false,
            ],
            [
                'value' => 'essentials.create_payroll',
                'label' => __('essentials::lang.add_payroll'),
                'default' => false,
            ],
            [
                'value' => 'essentials.update_payroll',
                'label' => __('essentials::lang.edit_payroll'),
                'default' => false,
            ],
            [
                'value' => 'essentials.delete_payroll',
                'label' => __('essentials::lang.delete_payroll'),
                'default' => false,
            ],
            [
                'value' => 'essentials.assign_todos',
                'label' => __('essentials::lang.assign_todos'),
                'default' => false,
            ],
            [
                'value' => 'essentials.add_todos',
                'label' => __('essentials::lang.add_todos'),
                'default' => false,
            ],
            [
                'value' => 'essentials.edit_todos',
                'label' => __('essentials::lang.edit_todos'),
                'default' => false,
            ],
            [
                'value' => 'essentials.delete_todos',
                'label' => __('essentials::lang.delete_todos'),
                'default' => false,
            ],
            [
                'value' => 'essentials.create_message',
                'label' => __('essentials::lang.create_message'),
                'default' => false,
            ],
            [
                'value' => 'essentials.view_message',
                'label' => __('essentials::lang.view_message'),
                'default' => false,
            ],
            [
                'value' => 'essentials.access_sales_target',
                'label' => __('essentials::lang.access_sales_target'),
                'default' => false,
            ],
        ];
    }

    /**
     * Superadmin package permissions
     *
     * @return array
     */
    public function superadmin_package()
    {
        return [
            [
                'name' => 'essentials_module',
                'label' => __('essentials::lang.essentials_module'),
                'default' => false,
            ],
        ];
    }

    /**
     * Adds Essentials menus
     *
     * @return null
     */
    public function modifyAdminMenu()
    {
        $module_util = new ModuleUtil();

        $business_id = session()->get('user.business_id');
        $is_essentials_enabled = (bool) $module_util->hasThePermissionInSubscription($business_id, 'essentials_module');

        // Agrupamento visual em "RH" e "CONHECIMENTO" acontece no frontend
        // (SIDEBAR_GROUPS em resources/js/Components/cockpit/Sidebar.tsx).
        // - HRM (top-level) → grupo RH
        // - Essenciais (dropdown com Tarefas/Mensagens/Documentos/Lembretes) → grupo RH
        // - Base de Conhecimento (top-level, extraído do dropdown) → grupo CONHECIMENTO
        if ($is_essentials_enabled) {
            $taxonomiaReact = app(\App\Services\FeatureFlagService::class)
                ->isOn('useV2Taxonomias', ['business_id' => (int) $business_id]);
            $taxonomia = fn (string $key, string $label, string $href): array => $taxonomiaReact
                ? ['key' => $key, 'label' => $label, 'href' => $href]
                : ['key' => $key, 'label' => $label, 'href' => $href, 'recarrega' => true];
            // Com a regra `menu_segue_permissao`, a aba só aparece para quem a tela deixa entrar.
            // Tipos de Folga e Configurações não dependem da regra: somem sempre para quem a rota
            // barra (auditoria Essentials 2026-12-22, D14; provado em HrmMenuRotaTest).
            /** @var mixed $eu */
            $eu = auth()->user();
            $livre = ! app(\App\Services\Acesso\RegrasDaEmpresa::class)->vale('menu_segue_permissao', (int) $business_id);
            $so = fn (bool $pode, array $aba): array => $livre || $pode ? [$aba] : [];
            $admin = (bool) $module_util->is_admin($eu, $business_id);
            Menu::modify('admin-sidebar-menu', function ($menu) use ($taxonomia, $eu, $so, $admin, $livre) {
                // ADR 0180 Fase 4 Wave D FINANÇAS+PESSOAS (2026-05-21): entry HRM é
                // principal do grupo PESSOAS — declara atalho kbd + primary action
                // + ghosts tabs no `attributes` propagados pelo LegacyMenuAdapter
                // pro frontend Sidebar.tsx (v3 5 grupos canon).
                //  - `shortcut` G H → atalho overlay (H = HRM)
                //  - `primary`     → "Novo colaborador" via /users/create core
                //    (UltimatePOS gerencia users no core, Essentials estende com
                //    department/designation/payroll)
                //  - `ghosts`      → sub-views da área /hrm/* + dashboard core users
                //
                // hrefs absolutos. Permission gates específicos (essentials.crud_*,
                // essentials.approve_leave, etc) continuam enforce nos Controllers.
                //
                // HRM (área /hrm/*) — entry principal do grupo pessoas
                $menu->url(
                        action([\Modules\Essentials\Http\Controllers\DashboardController::class, 'hrmDashboard']),
                        __('essentials::lang.hrm'),
                        [
                            'icon'     => 'fa fas fa-users',
                            'active'   => request()->segment(1) == 'hrm',
                            'style'    => config('app.env') == 'demo' ? 'background-color: #605ca8 !important;' : '',
                            'shortcut' => 'G H',
                            'primary'  => ! $livre && ! $eu->can('user.create') ? null : [
                                'label'    => 'Novo colaborador',
                                'href'     => '/users/create',
                                'shortcut' => 'N',
                            ],
                            'ghosts'   => [
                                ['key' => 'dashboard',    'label' => 'Dashboard HRM',  'href' => '/hrm/dashboard'],
                                ...$so($eu->can('user.view') || $eu->can('user.create'), ['key' => 'colaboradores','label' => 'Colaboradores',  'href' => '/users']),
                                ...$so($eu->can('essentials.crud_all_leave') || $eu->can('essentials.crud_own_leave'), ['key' => 'leave', 'label' => 'Solicitações', 'href' => '/hrm/leave']),
                                ...($eu->can('essentials.crud_leave_type') ? [['key' => 'leave-type', 'label' => 'Tipos de Folga', 'href' => '/hrm/leave-type']] : []),
                                ['key' => 'holiday',      'label' => 'Feriados',       'href' => '/hrm/holiday'],
                                // [W] 2026-11-06: tela existia (SalesTargetController, Page Essentials/Metas) sem
                                // porta no menu. Rótulo e posição do protótipo (`data.jsx`, ghosts do HRM: hrm-metas).
                                ...$so($eu->can('essentials.access_sales_target'), ['key' => 'sales-target', 'label' => 'Metas de venda', 'href' => '/hrm/sales-target']),
                                // Departamentos e Cargos: a tela de cadastro (TaxonomyController, type=hrm_*) existia
                                // sem aba. Rótulo e posição do protótipo (`hrm-page.jsx`, constante TABS). `recarrega`
                                // enquanto a tela React não está ligada para a empresa: a rota responde Blade.
                                $taxonomia('departments', 'Departamentos', '/taxonomies?type=hrm_department'),
                                $taxonomia('designations', 'Cargos', '/taxonomies?type=hrm_designation'),
                                ['key' => 'payroll',      'label' => 'Folha',          'href' => '/hrm/payroll'],
                                ...($admin ? [['key' => 'settings', 'label' => 'Configurações', 'href' => '/hrm/settings']] : []),
                            ],
                        ]
                    )
                ->order(87);

                // Base de Conhecimento — top-level (vai pra grupo CONHECIMENTO no frontend)
                //
                // 2026-05-22: módulo `KB` canon (ADR 0180 Wave C, route /kb) declara
                // o MESMO label "Base de Conhecimento" via Modules/KB/Http/Controllers/
                // DataController@modifyAdminMenu — causa item duplicado na sidebar
                // pra subscribers que têm os dois módulos ativos. Solução:
                //   - Quando KB está instalado, escondemos a entrada Essentials (KB
                //     vira o canon visível e mantém o histórico do Essentials acessível
                //     via /knowledge-base direto, sem quebrar bookmarks/links).
                //   - Quando só Essentials está ativo (cliente legacy sem KB),
                //     mantemos a entrada original — comportamento pré-mudança.
                $kb_canon_ativo = (new ModuleUtil())->isModuleInstalled('KB');
                if (! $kb_canon_ativo) {
                    $menu->url(
                            action([\Modules\Essentials\Http\Controllers\KnowledgeBaseController::class, 'index']),
                            __('essentials::lang.knowledge_base'),
                            ['icon' => 'fa fas fa-book', 'active' => request()->segment(1) == 'knowledge-base']
                        )
                    ->order(89);
                }

                // Dropdown "Essentials" — Tarefas, Mensagens, Documentos, Lembretes
                $menu->dropdown(
                    __('essentials::lang.essentials'),
                    function ($sub) use ($eu, $livre) {
                        $sub->url(
                            action([\Modules\Essentials\Http\Controllers\ToDoController::class, 'index']),
                            __('essentials::lang.todo'),
                            ['icon' => 'fa fas fa-check-circle']
                        );
                        if ($livre || $eu->can('essentials.view_message') || $eu->can('essentials.create_message')) {
                            $sub->url(
                                action([\Modules\Essentials\Http\Controllers\EssentialsMessageController::class, 'index']),
                                __('essentials::lang.messages'),
                                ['icon' => 'fa fas fa-comments']
                            );
                        }
                        $sub->url(
                            action([\Modules\Essentials\Http\Controllers\DocumentController::class, 'index']),
                            __('essentials::lang.document'),
                            ['icon' => 'fa fas fa-file-alt']
                        );
                        $sub->url(
                            action([\Modules\Essentials\Http\Controllers\ReminderController::class, 'index']),
                            __('essentials::lang.reminder'),
                            ['icon' => 'fa fas fa-bell']
                        );
                    },
                    ['icon' => 'fa fas fa-cube', 'active' => request()->segment(1) == 'essentials', 'style' => config('app.env') == 'demo' ? 'background-color: #001f3f !important;' : '']
                )
                ->order(88);
            });
        }
    }

    /**
     * Function to add essential module taxonomies
     *
     * @return array
     */
    public function addTaxonomies()
    {
        return [
            'hrm_department' => [
                'taxonomy_label' => __('essentials::lang.department'),
                'heading' => __('essentials::lang.departments'),
                'sub_heading' => __('essentials::lang.manage_departments'),
                'enable_taxonomy_code' => true,
                'taxonomy_code_label' => __('essentials::lang.department_id'),
                'taxonomy_code_help_text' => __('essentials::lang.department_code_help'),
                'enable_sub_taxonomy' => false,
                'navbar' => 'essentials::layouts.nav_hrm',
            ],

            'hrm_designation' => [
                'taxonomy_label' => __('essentials::lang.designation'),
                'heading' => __('essentials::lang.designations'),
                'sub_heading' => __('essentials::lang.manage_designations'),
                'enable_taxonomy_code' => false,
                'taxonomy_code_help_text' => __('essentials::lang.designation_code_help'),
                'enable_sub_taxonomy' => false,
                'navbar' => 'essentials::layouts.nav_hrm',
            ],
        ];
    }

    /**
     * Function to generate view parts
     *
     * @param  array  $data
     */
    public function moduleViewPartials($data)
    {
        if ($data['view'] == 'manage_user.create' || $data['view'] == 'manage_user.edit') {
            $business_id = session()->get('business.id');
            $departments = Category::forDropdown($business_id, 'hrm_department');
            $designations = Category::forDropdown($business_id, 'hrm_designation');
            $pay_comoponenets = EssentialsAllowanceAndDeduction::forDropdown($business_id);

            $user = ! empty($data['user']) ? $data['user'] : null;

            $allowance_deduction_ids = [];
            if (! empty($user)) {
                $allowance_deduction_ids = EssentialsUserAllowancesAndDeduction::where('user_id', $user->id)
                                            ->pluck('allowance_deduction_id')
                                            ->toArray();
            }

            $locations = BusinessLocation::forDropdown($business_id, false, false, true, false);

            return view('essentials::partials.user_form_part', compact('departments', 'designations', 'user', 'pay_comoponenets', 'allowance_deduction_ids', 'locations'))
                ->render();
        } elseif ($data['view'] == 'manage_user.show') {
            $user = ! empty($data['user']) ? $data['user'] : null;
            $user_department = Category::find($user->essentials_department_id);
            $user_designstion = Category::find($user->essentials_designation_id);
            $work_location = BusinessLocation::find($user->location_id);

            return view('essentials::partials.user_details_part', compact('user_department', 'user_designstion', 'user', 'work_location'))
                ->render();
        }
    }

    /**
     * Function to process model after being saved
     *
     * @param  array  $data['event' => 'Event name', 'model_instance' => 'Model instance']
     */
    public function afterModelSaved($data)
    {
        // Antes era `$data['event'] = 'user_saved'` (atribuição, sempre verdadeira) e rodava em
        // toda empresa, com ou sem o pacote do Essentials (auditoria Essentials 2026-12-22, D5/D17).
        if (($data['event'] ?? null) !== 'user_saved') {
            return;
        }
        $user = $data['model_instance'] ?? null;
        if (! $user instanceof User) {
            return;
        }
        if (! (new ModuleUtil())->hasThePermissionInSubscription($user->business_id, 'essentials_module')) {
            return;
        }

        $user->setAttribute('essentials_department_id', request()->input('essentials_department_id'));
        $user->setAttribute('essentials_designation_id', request()->input('essentials_designation_id'));
        $user->setAttribute('essentials_salary', $this->salarioParaGravar(request()->input('essentials_salary'), $user->getAttribute('essentials_salary')));
        $user->setAttribute('essentials_pay_period', request()->input('essentials_pay_period'));
        $user->setAttribute('essentials_pay_cycle', request()->input('essentials_pay_cycle'));
        $user->setAttribute('location_id', request()->input('location_id'));
        $user->save();

        $non_deleteable_pc_ids = $this->getNonDeletablePayComponents($user->business_id, $user->id);

        //delete  existing pay component
        EssentialsUserAllowancesAndDeduction::where('user_id', $user->id)
                ->whereNotIn('allowance_deduction_id', $non_deleteable_pc_ids)
                ->delete();

        //if pay component exist add to db
        if (! empty(request()->input('pay_components'))) {
            $pay_components = request()->input('pay_components');
            foreach ($pay_components as $key => $pay_component) {
                EssentialsUserAllowancesAndDeduction::insert(['user_id' => $user->id, 'allowance_deduction_id' => $pay_component]);
            }
        }
    }

    /**
     * Salário como o formulário manda → número para a coluna decimal(22,4).
     *
     * O campo do drawer aceita "1.500,00"; gravado cru, o MySQL não-estrito guardava 1.5. O parser é
     * o `num_uf` do projeto (vírgula = decimal; ponto + 3 dígitos = milhar; ponto + 4 ou mais = decimal).
     * Vazio → null, como antes. Se o texto é o próprio valor atual como o drawer o carrega
     * (`(string) (float)`, ex. "1234.567"), o valor atual fica: sem isso o `num_uf` leria aquele ponto
     * como milhar.
     */
    private function salarioParaGravar($valor, $atual)
    {
        if ($valor === null || trim((string) $valor) === '') {
            return null;
        }
        if ($atual !== null && $atual !== '' && trim((string) $valor) === (string) (float) $atual) {
            return $atual;
        }

        return (new ModuleUtil())->num_uf(trim((string) $valor));
    }

    public function profitLossReportData($data)
    {
        $business_id = $data['business_id'];
        $location_id = ! empty($data['location_id']) ? $data['location_id'] : null;
        $start_date = ! empty($data['start_date']) ? $data['start_date'] : null;
        $end_date = ! empty($data['end_date']) ? $data['end_date'] : null;
        $user_id = ! empty($data['user_id']) ? $data['user_id'] : null;

        $total_payroll = $this->__getTotalPayroll(
            $business_id,
            $start_date,
            $end_date,
            $location_id,
            $user_id
        );

        $report_data = [
            //left side data
            [
                [
                    'value' => $total_payroll,
                    'label' => __('essentials::lang.total_payroll'),
                    'add_to_net_profit' => true,
                ],
            ],

            //right side data
            [],
        ];

        return $report_data;
    }

    /**
     * Calculates total payroll
     *
     * @param  int  $business_id
     * @param  string  $start_date = null
     * @param  string  $end_date = null
     * @param  int  $location_id = null
     * @return array
     */
    private function __getTotalPayroll(
        $business_id,
        $start_date = null,
        $end_date = null,
        $location_id = null,
        $user_id = null
        ) {
        $transactionUtil = new TransactionUtil();

        $transaction_totals = $transactionUtil->getTransactionTotals(
            $business_id,
            ['payroll'],
            $start_date,
            $end_date,
            $location_id,
            $user_id
            );

        return $transaction_totals['total_payroll'];
    }

    /**
     * Fetches all calender events for the module
     *
     * @param  array  $data
     * @return array
     */
    public function calendarEvents($data)
    {
        $events = [];
        if (in_array('todo', $data['events'])) {
            $todos = ToDo::where('business_id', $data['business_id'])
                            ->with(['users'])
                            ->where(function ($query) use ($data) {
                                $query->where('created_by', $data['user_id'])
                                    ->orWhereHas('users', function ($q) use ($data) {
                                        $q->where('user_id', $data['user_id']);
                                    });
                            })
                            ->whereBetween(DB::raw('date(date)'), [$data['start_date'], $data['end_date']])
                            ->get();

            foreach ($todos as $todo) {
                $events[] = [
                    'title' => $todo->task,
                    'start' => $todo->date,
                    'end' => $todo->end_date,
                    'url' => action([\Modules\Essentials\Http\Controllers\ToDoController::class, 'show'], [$todo->id]),
                    'backgroundColor' => '#33006F',
                    'borderColor' => '#33006F',
                    'event_type' => 'todo',
                    'allDay' => false,
                ];
            }
        }

        if (in_array('holiday', $data['events'])) {
            $holidays_query = EssentialsHoliday::where('business_id', $data['business_id']);

            if (! empty($data['user_id'])) {
                $user = User::where('business_id', $data['business_id'])->find($data['user_id']);
                $permitted_locations = $user->permitted_locations();
                if ($permitted_locations != 'all') {
                    $holidays_query->where(function ($query) use ($permitted_locations) {
                        $query->whereIn('location_id', $permitted_locations)
                            ->orWhereNull('location_id');
                    });
                }
            }

            if (! empty($data['location_id'])) {
                $holidays_query->where('location_id', $data['location_id']);
            }

            $holidays = $holidays_query->whereDate('start_date', '>=',
                            $data['start_date'])
                            ->whereDate('start_date', '<=', $data['end_date'])
                            ->get();

            foreach ($holidays as $holiday) {
                $events[] = [
                    'title' => $holiday->name,
                    'start' => $holiday->start_date,
                    'end' => $holiday->end_date,
                    'url' => action([\Modules\Essentials\Http\Controllers\EssentialsHolidayController::class, 'index']),
                    'backgroundColor' => '#568203',
                    'borderColor' => '#568203',
                    'allDay' => true,
                    'event_type' => 'holiday',
                ];
            }
        }

        if (in_array('leaves', $data['events'])) {
            $leaves_query = EssentialsLeave::where('essentials_leaves.business_id', $data['business_id'])
                        ->join('users as u', 'u.id', '=', 'essentials_leaves.user_id')
                        ->join('essentials_leave_types as lt', 'lt.id', '=', 'essentials_leaves.essentials_leave_type_id')
                        ->select([
                            'essentials_leaves.id',
                            DB::raw("CONCAT(COALESCE(u.surname, ''), ' ', COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) as user"),
                            'lt.leave_type',
                            'start_date',
                            'end_date',
                        ]);

            if (! empty($data['user_id'])) {
                $leaves_query->where('essentials_leaves.user_id', $data['user_id']);
            }

            $leaves = $leaves_query->whereDate('essentials_leaves.start_date', '>=', $data['start_date'])
                            ->whereDate('essentials_leaves.start_date', '<=', $data['end_date'])
                            ->get();
            foreach ($leaves as $leave) {
                $events[] = [
                    'title' => $leave->user,
                    'title_html' => $leave->user.'<br>'.$leave->leave_type,
                    'start' => $leave->start_date,
                    'end' => $leave->end_date,
                    'url' => action([\Modules\Essentials\Http\Controllers\EssentialsLeaveController::class, 'index']),
                    'backgroundColor' => '#BA0021',
                    'borderColor' => '#BA0021',
                    'allDay' => true,
                    'event_type' => 'leaves',
                ];
            }
        }

        if (in_array('reminder', $data['events'])) {
            $reminder_events = Reminder::getReminders($data);
            $events = array_merge($events, $reminder_events);
        }

        return $events;
    }

    /**
     * List of calendar event types
     *
     * @return array
     */
    public function eventTypes()
    {
        return [
            'todo' => [
                'label' => __('essentials::lang.todo'),
                'color' => '#33006F',
            ],
            'holiday' => [
                'label' => __('essentials::lang.holidays'),
                'color' => '#568203',
            ],
            'leaves' => [
                'label' => __('essentials::lang.leaves'),
                'color' => '#BA0021',
            ],
            'reminder' => [
                'label' => __('essentials::lang.reminders'),
                'color' => '#ff851b',
            ],
        ];
    }

    /**
     * Returns addtional js, css, html and files which
     * will be included in the app layout
     *
     * @return array
     */
    public function get_additional_script()
    {
        $additional_js = '';
        $additional_css = '';
        $additional_html =
        '<div class="modal fade" id="task_modal" tabindex="-1" role="dialog" 
        aria-labelledby="gridSystemModalLabel">
        </div>';
        $additional_views = ['essentials::todo.todo_javascript'];

        return [
            'additional_js' => $additional_js,
            'additional_css' => $additional_css,
            'additional_html' => $additional_html,
            'additional_views' => $additional_views,
        ];
    }

    /**
     * Returns pay components who has applicable date
     * and assigned to given user
     *
     * @return array
     */
    public function getNonDeletablePayComponents($business_id, $user_id)
    {
        $ads = EssentialsAllowanceAndDeduction::join('essentials_user_allowance_and_deductions as euad', 'euad.allowance_deduction_id', '=', 'essentials_allowances_and_deductions.id')
                ->whereNotNull('essentials_allowances_and_deductions.applicable_date')
                ->where('business_id', $business_id)
                ->where('euad.user_id', $user_id)
                ->get();

        $ids = $ads->pluck('id')->toArray();

        return $ids;
    }

    /**
     * Returns todo dropdown
     *
     * @param $business_id
     * @return array
     */
    public function getTodosDropdown($business_id)
    {
        $todos = ToDo::where('business_id', $business_id)
                    ->select(DB::raw("CONCAT(task, ' (', task_id , ')') AS task_name"), 'id')
                    ->pluck('task_name', 'id')
                    ->toArray();

        return $todos;
    }

    /**
     * Returns task for user
     *
     * @param $user_id
     * @return array
     */
    public function getAssignedTaskForUser($user_id)
    {
        $task_ids = DB::table('essentials_todos_users')
                    ->where('user_id', $user_id)
                    ->pluck('todo_id')
                    ->toArray();

        return $task_ids;
    }
}
