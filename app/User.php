<?php

namespace App;

use DB;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory;
    use Notifiable;
    use SoftDeletes;
    use HasRoles {
        hasAnyPermission as private temAlgumaPermissao;
    }
    use HasApiTokens;

    /**
     * Override do Passport password grant.
     * Rejeita login se business tem officeimpresso_bloqueado=1 (aplicavel
     * apenas pra clients Delphi — identificados pelo client_id da request).
     * Nao muda contrato Delphi: mesma resposta OAuth padrao de credencial
     * errada (400 invalid_grant), que o Delphi ja trata.
     *
     * ⚠️ Medido em 2026-10-01 (prod, só leitura): NÃO é aqui que o cliente bloqueado
     * é barrado. A checagem olha a empresa do USUÁRIO do login, e em 90 dias os 19.737
     * tokens do client 39 foram de um único usuário do business 1 (o login compartilhado
     * que atende as 50 empresas) — 0 `login_error` no período. O bloqueio de licença
     * real é o da API do Connector (Api\LicencaComputadorController e
     * OImpressoRegistroController), que resolve a empresa pelo CNPJ/HD da máquina.
     */
    public function validateForPassportPasswordGrant($password)
    {
        // O usuário central do programa de mesa atende todas as empresas: não entra no limite por conta.
        $central = in_array((int) $this->id, array_map('intval', (array) config('connector.delphi_master_user_ids', [])), true);
        if (! $central && \App\Services\Acesso\TentativasDeSenha::espera((string) $this->username, request()) > 0) {
            app(\App\Services\Acesso\HistoricoDeEntradas::class)->anotar($this, 'muitas_tentativas', canal: 'app');

            return false;
        }
        if (! Hash::check($password, $this->password)) {
            if (! $central) {
                \App\Services\Acesso\TentativasDeSenha::errou((string) $this->username);
                app(\App\Services\Acesso\HistoricoDeEntradas::class)->anotar($this, 'senha_errada', canal: 'app');
            }

            return false;
        }

        // O /oauth/token não passa pelo LoginController: sem repetir aqui as travas do login
        // web, usuário desligado (ou de empresa inativa) continua tirando token.
        $motivo = \App\Auth\AppMobileOAuth::bloqueioNoPasswordGrant($this, (int) request()->input('client_id'));
        if ($motivo !== null) {
            \Log::info('oauth.password_grant.recusado', [
                'motivo' => $motivo,
                'user_id' => $this->id,
                'client_id' => (int) request()->input('client_id'),
            ]);

            return false;
        }

        // Quem usa segundo fator manda o código junto (`codigo`); prazo, horário e rede também valem aqui.
        // O usuário central do programa de mesa fica de fora: ele atende todas as empresas.
        if (! $central) {
            \App\Services\Acesso\TentativasDeSenha::acertou((string) $this->username);
            $fator = app(\App\Services\Acesso\SegundoFator::class);
            $acesso = app(\App\Services\Acesso\SituacaoDoAcesso::class)->motivoDoBloqueio($this, request()) !== null
                || app(\App\Services\Acesso\RegrasDaEmpresa::class)->contaParada($this) !== null ? 'recusado'
                : (($fator->ligado($this) || $fator->exigido($this)) && ! (is_string(request()->input('codigo')) && $fator->conferirComLimite($this, fn () => $fator->confere($this, request()->input('codigo')))) ? 'codigo_errado' : null);
            app(\App\Services\Acesso\HistoricoDeEntradas::class)->anotar($this, $acesso ?? 'entrou', canal: 'app');
            if ($acesso !== null) {
                \Log::info('oauth.password_grant.recusado', ['motivo' => $acesso, 'user_id' => $this->id]);

                return false;
            }
        }

        // Clients de desktop Delphi (officeimpresso). Se adicionar novos,
        // listar aqui — validacao so bloqueia desktop, nao usuarios web.
        $desktopClients = (array) config('connector.desktop_client_ids', [39, 107]); // WR Server, Registro do OfficeImpresso Offliine
        $clientId = (int) request()->input('client_id');

        if (in_array($clientId, $desktopClients, true)) {
            $business = \App\Business::find($this->business_id);
            if ($business && $business->officeimpresso_bloqueado) {
                // Loga a rejeicao em licenca_log pra trilha de auditoria
                try {
                    \DB::table('licenca_log')->insert([
                        'event'         => 'login_error',
                        'user_id'       => $this->id,
                        'business_id'   => $this->business_id,
                        'client_id'     => (string) $clientId,
                        'ip'            => request()->ip(),
                        'user_agent'    => substr(request()->userAgent() ?? '', 0, 500),
                        'endpoint'      => '/oauth/token',
                        'http_method'   => 'POST',
                        'http_status'   => 400,
                        'error_code'    => 'business_blocked',
                        'error_message' => 'Empresa bloqueada no modulo Officeimpresso',
                        'metadata'      => json_encode(['business_blocked' => true, 'was_blocked' => true]),
                        'source'        => 'passport_enforce',
                        'created_at'    => now(),
                    ]);
                } catch (\Throwable $e) { /* nao impede a rejeicao */ }
                return false;
            }
        }

        return true;
    }

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = ['id'];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token',
    ];

    // change api guard to web
    protected $guard_name = 'web';

    /**
     * The attributes that should be mutated to dates.
     *
     * @var array
     */

    /**
     * Get the business that owns the user.
     */
    public function business()
    {
        return $this->belongsTo(\App\Business::class);
    }

    public function scopeUser($query)
    {
        return $query->where('users.user_type', 'user');
    }

    /**
     * The contact the user has access to.
     * Applied only when selected_contacts is true for a user in
     * users table
     */
    public function contactAccess()
    {
        return $this->belongsToMany(\App\Contact::class, 'user_contact_access');
    }

    /**
     * Get all of the users's notes & documents.
     */
    public function documentsAndnote()
    {
        return $this->morphMany(\App\DocumentAndNote::class, 'notable');
    }

    /**
     * Creates a new user based on the input provided.
     *
     * @return object
     */
    public static function create_user($details)
    {
        $user = User::create([
            'surname' => $details['surname'],
            'first_name' => $details['first_name'],
            'last_name' => $details['last_name'],
            'username' => $details['username'],
            'email' => $details['email'],
            'password' => Hash::make($details['password']),
            'language' => ! empty($details['language']) ? $details['language'] : 'en',
        ]);

        return $user;
    }

    /**
     * Gives locations permitted for the logged in user
     *
     * @param: int $business_id
     *
     * @return string or array
     */
    public function permitted_locations($business_id = null)
    {
        $user = $this;

        if ($user->can('access_all_locations')) {
            return 'all';
        } else {
            $business_id = ! is_null($business_id) ? $business_id : null;
            if (empty($business_id) && auth()->check()) {
                $business_id = auth()->user()->business_id;
            }
            if (empty($business_id) && session()->has('business')) {
                $business_id = session('business.id');
            }

            $permitted_locations = [];
            $all_locations = BusinessLocation::where('business_id', $business_id)->get();
            $permissions = $user->permissions->pluck('name')->all();
            $titular = app(\App\Services\Acesso\Substituicao::class)->de($user);
            if ($titular !== null) {
                $permissions = array_merge($permissions, $titular->permissions->pluck('name')->all());
            }
            foreach ($all_locations as $location) {
                if (in_array('location.'.$location->id, $permissions)) {
                    $permitted_locations[] = $location->id;
                }
            }

            return $permitted_locations;
        }
    }

    /**
     * Quem substitui alguém também tem o que o titular tem. As telas de venda perguntam por aqui, e não por
     * `can()`, onde a substituição já valia.
     */
    public function hasAnyPermission(...$permissions): bool
    {
        $substituicao = app(\App\Services\Acesso\Substituicao::class);

        return $this->temAlgumaPermissao(...$permissions) || ($substituicao->de($this) !== null
            && collect($permissions)->flatten()->contains(fn ($p) => $substituicao->permite($this, $p instanceof \UnitEnum ? (string) ($p->value ?? $p->name) : (is_object($p) ? (string) $p->name : (string) $p))));
    }

    /**
     * Returns if a user can access the input location
     *
     * @param: int $location_id
     *
     * @return bool
     */
    public static function can_access_this_location($location_id, $business_id = null)
    {
        $permitted_locations = auth()->user()->permitted_locations($business_id);

        if ($permitted_locations == 'all' || in_array($location_id, $permitted_locations)) {
            return true;
        }

        return false;
    }

    public function scopeOnlyPermittedLocations($query)
    {
        $user = auth()->user();
        $permitted_locations = $user->permitted_locations();
        $is_admin = $user->hasAnyPermission('Admin#'.$user->business_id);
        if ($permitted_locations != 'all' && ! $user->can('superadmin') && ! $is_admin) {
            $permissions = ['access_all_locations'];
            foreach ($permitted_locations as $location_id) {
                $permissions[] = 'location.'.$location_id;
            }

            return $query->whereHas('permissions', function ($q) use ($permissions) {
                $q->whereIn('permissions.name', $permissions);
            });
        } else {
            return $query;
        }
    }

    /**
     * Return list of users dropdown for a business
     *
     * @param $business_id int
     * @param $prepend_none = true (boolean)
     * @param $include_commission_agents = false (boolean)
     * @return array users
     */
    public static function forDropdown($business_id, $prepend_none = true, $include_commission_agents = false, $prepend_all = false, $check_location_permission = false)
    {
        $query = User::where('business_id', $business_id)
                    ->user();

        if (! $include_commission_agents) {
            $query->where('is_cmmsn_agnt', 0);
        }

        if ($check_location_permission) {
            $query->onlyPermittedLocations();
        }

        $all_users = $query->select('id', DB::raw("CONCAT(COALESCE(surname, ''),' ',COALESCE(first_name, ''),' ',COALESCE(last_name,'')) as full_name"))->get();
        $users = $all_users->pluck('full_name', 'id');

        //Prepend none
        if ($prepend_none) {
            $users = $users->prepend(__('lang_v1.none'), '');
        }

        //Prepend all
        if ($prepend_all) {
            $users = $users->prepend(__('lang_v1.all'), '');
        }

        return $users;
    }

    /**
     * Return list of sales commission agents dropdown for a business
     *
     * @param $business_id int
     * @param $prepend_none = true (boolean)
     * @return array users
     */
    public static function saleCommissionAgentsDropdown($business_id, $prepend_none = true)
    {
        $all_cmmsn_agnts = User::where('business_id', $business_id)
                        ->where('is_cmmsn_agnt', 1)
                        ->select('id', DB::raw("CONCAT(COALESCE(surname, ''),' ',COALESCE(first_name, ''),' ',COALESCE(last_name,'')) as full_name"));

        $users = $all_cmmsn_agnts->pluck('full_name', 'id');

        //Prepend none
        if ($prepend_none) {
            $users = $users->prepend(__('lang_v1.none'), '');
        }

        return $users;
    }

    /**
     * Return list of users dropdown for a business
     *
     * @param $business_id int
     * @param $prepend_none = true (boolean)
     * @param $prepend_all = false (boolean)
     * @return array users
     */
    public static function allUsersDropdown($business_id, $prepend_none = true, $prepend_all = false)
    {
        $all_users = User::where('business_id', $business_id)
                        ->select('id', DB::raw("CONCAT(COALESCE(surname, ''),' ',COALESCE(first_name, ''),' ',COALESCE(last_name,'')) as full_name"));

        $users = $all_users->pluck('full_name', 'id');

        //Prepend none
        if ($prepend_none) {
            $users = $users->prepend(__('lang_v1.none'), '');
        }

        //Prepend all
        if ($prepend_all) {
            $users = $users->prepend(__('lang_v1.all'), '');
        }

        return $users;
    }

    /**
     * Get the user's full name.
     *
     * @return string
     */
    public function getUserFullNameAttribute()
    {
        return "{$this->surname} {$this->first_name} {$this->last_name}";
    }

    /**
     * Nome do usuário para EXIBIÇÃO em tela (saudação, autoria, avatar).
     *
     * Mesmo idioma que `HandleInertiaRequests::share()` já usa para montar
     * `auth.user.name` — first_name + last_name, e é de propósito que o
     * `surname` fique de fora.
     *
     * ⛔ NÃO troque por `user_full_name`: o `surname` do UltimatePOS é o
     * PREFIXO (`resources/views/user/profile.blade.php:78` rotula o campo
     * como `__('business.prefix')`, placeholder `prefix_placeholder`), então
     * `user_full_name` devolve "Sr. Wagner Rocha" e todo consumidor que faz
     * `split(' ')[0]` — como o Painel da Jana — passaria a exibir "Sr.".
     *
     * ⛔ NÃO volte para `->name`: a tabela `users` NÃO TEM essa coluna
     * (`2014_10_12_000000_create_users_table.php:17-27` declara surname,
     * first_name, last_name, username, email, password, language) e o model
     * não tem accessor para ela. Ler `->name` devolve null em silêncio — foi
     * o defeito que este atributo veio consertar, medido em produção em
     * 2026-09-18: o Painel da Jana exibia "Ações que VOCÊ sugere" e
     * "Boa tarde." sem nome, em todos os tenants.
     */
    public function getNomeExibicaoAttribute(): string
    {
        return trim($this->first_name.' '.($this->last_name ?? ''));
    }

    /**
     * Return true/false based on selected_contact access
     *
     * @return bool
     */
    public static function isSelectedContacts($user_id)
    {
        $user = User::findOrFail($user_id);

        return (bool) $user->selected_contacts;
    }

    public function getRoleNameAttribute()
    {
        $role_name_array = $this->getRoleNames();
        $role_name = ! empty($role_name_array[0]) ? explode('#', $role_name_array[0])[0] : '';

        return $role_name;
    }

    public function media()
    {
        return $this->morphOne(\App\Media::class, 'model');
    }

    /**
     * Find the user instance for the given username.
     *
     * @param  string  $username
     * @return \App\User
     */
    public function findForPassport($username)
    {
        return $this->where('username', $username)->first();
    }

    /**
     * Get the contact for the user.
     */
    public function contact()
    {
        return $this->belongsTo(\Modules\Crm\Entities\CrmContact::class, 'crm_contact_id');
    }

    /**
     * Get the products image.
     *
     * @return string
     */
    public function getImageUrlAttribute()
    {
        if (isset($this->media->display_url)) {
            $img_src = $this->media->display_url;
        } else {
            $img_src = 'https://ui-avatars.com/api/?name='.$this->first_name;
        }

        return $img_src;
    }
}
