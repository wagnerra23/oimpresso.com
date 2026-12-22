---
name: "SUPERFÍCIE — Cms"
description: "Índice GERADO dos artefatos do módulo Cms reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: Cms
---

# 🗺️ Superfície de código — Cms

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs Cms --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/Cms/**` + `resources/js/Pages/Cms/**` + `resources/js/Pages/Admin/**` (namespaces Inertia `Cms`, `Admin`, declarados em `module-surface.mjs::PAGES_NS` porque diferem do nome do módulo `Cms` — confira com `--namespaces`), separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 168 arquivos em 17 papéis.

## Controllers — 5

- [CmsController.php](../../../Modules/Cms/Http/Controllers/CmsController.php)
- [CmsPageController.php](../../../Modules/Cms/Http/Controllers/CmsPageController.php)
- [DataController.php](../../../Modules/Cms/Http/Controllers/DataController.php)
- [InstallController.php](../../../Modules/Cms/Http/Controllers/InstallController.php)
- [SettingsController.php](../../../Modules/Cms/Http/Controllers/SettingsController.php)

## Requests (validação) — 9

- [DeleteCmsPageRequest.php](../../../Modules/Cms/Http/Requests/DeleteCmsPageRequest.php)
- [StoreBlogPostRequest.php](../../../Modules/Cms/Http/Requests/StoreBlogPostRequest.php)
- [StoreCmsPageRequest.php](../../../Modules/Cms/Http/Requests/StoreCmsPageRequest.php)
- [StoreCmsSettingsRequest.php](../../../Modules/Cms/Http/Requests/StoreCmsSettingsRequest.php)
- [SubmitContactFormRequest.php](../../../Modules/Cms/Http/Requests/SubmitContactFormRequest.php)
- [UpdateCmsPageRequest.php](../../../Modules/Cms/Http/Requests/UpdateCmsPageRequest.php)
- [UpdateCmsSiteDetailsRequest.php](../../../Modules/Cms/Http/Requests/UpdateCmsSiteDetailsRequest.php)
- [UpdateSiteDetailsRequest.php](../../../Modules/Cms/Http/Requests/UpdateSiteDetailsRequest.php)
- [UpdateSiteHomeRequest.php](../../../Modules/Cms/Http/Requests/UpdateSiteHomeRequest.php)

## Services — 4

- [CmsLeadService.php](../../../Modules/Cms/Services/CmsLeadService.php)
- [CmsPageService.php](../../../Modules/Cms/Services/CmsPageService.php)
- [CmsRenderService.php](../../../Modules/Cms/Services/CmsRenderService.php)
- [SiteContentService.php](../../../Modules/Cms/Services/SiteContentService.php)

## Models / Entities — 3

- [CmsPage.php](../../../Modules/Cms/Entities/CmsPage.php)
- [CmsPageMeta.php](../../../Modules/Cms/Entities/CmsPageMeta.php)
- [CmsSiteDetail.php](../../../Modules/Cms/Entities/CmsSiteDetail.php)

## Console / Commands — 2

- [CmsHealthCommand.php](../../../Modules/Cms/Console/Commands/CmsHealthCommand.php)
- [ImportWpOfficeImpressoCommand.php](../../../Modules/Cms/Console/ImportWpOfficeImpressoCommand.php)

## Providers — 2

- [CmsServiceProvider.php](../../../Modules/Cms/Providers/CmsServiceProvider.php)
- [RouteServiceProvider.php](../../../Modules/Cms/Providers/RouteServiceProvider.php)

## Rotas — 2

- [api.php](../../../Modules/Cms/Routes/api.php)
- [web.php](../../../Modules/Cms/Routes/web.php)

## Migrations (schema) — 9

- [2022_08_04_143146_create_cms_pages_table.php](../../../Modules/Cms/Database/Migrations/2022_08_04_143146_create_cms_pages_table.php)
- [2022_09_10_161849_add_layout_column_to_cms_pages_table.php](../../../Modules/Cms/Database/Migrations/2022_09_10_161849_add_layout_column_to_cms_pages_table.php)
- [2022_09_10_163209_create_cms_site_details_table.php](../../../Modules/Cms/Database/Migrations/2022_09_10_163209_create_cms_site_details_table.php)
- [2022_09_15_122547_create_cms_page_metas_table.php](../../../Modules/Cms/Database/Migrations/2022_09_15_122547_create_cms_page_metas_table.php)
- [2022_09_16_130337_create_default_data_for_cms.php](../../../Modules/Cms/Database/Migrations/2022_09_16_130337_create_default_data_for_cms.php)
- [2026_09_23_180000_cms_home_destaques_troca_seed_pelo_conteudo_do_site.php](../../../Modules/Cms/Database/Migrations/2026_09_23_180000_cms_home_destaques_troca_seed_pelo_conteudo_do_site.php)
- [2026_12_11_180000_cms_paginas_por_ramo_do_texto_de_venda.php](../../../Modules/Cms/Database/Migrations/2026_12_11_180000_cms_paginas_por_ramo_do_texto_de_venda.php)
- [2026_12_22_090000_cms_site_sem_texto_de_exemplo.php](../../../Modules/Cms/Database/Migrations/2026_12_22_090000_cms_site_sem_texto_de_exemplo.php)
- [2026_12_22_100000_cms_pagina_da_jana.php](../../../Modules/Cms/Database/Migrations/2026_12_22_100000_cms_pagina_da_jana.php)

## Seeders — 1

- [CmsDatabaseSeeder.php](../../../Modules/Cms/Database/Seeders/CmsDatabaseSeeder.php)

## Config — 2

- [config.php](../../../Modules/Cms/Config/config.php)
- [retention.php](../../../Modules/Cms/Config/retention.php)

## Views (Blade) — 45

- [chat_widget.blade.php](../../../Modules/Cms/Resources/views/components/chat_widget/chat_widget.blade.php)
- [color-black.blade.php](../../../Modules/Cms/Resources/views/components/chat_widget/css/chat-widget-colors/color-black.blade.php)
- [color-blue.blade.php](../../../Modules/Cms/Resources/views/components/chat_widget/css/chat-widget-colors/color-blue.blade.php)
- [color-green.blade.php](../../../Modules/Cms/Resources/views/components/chat_widget/css/chat-widget-colors/color-green.blade.php)
- [color-orange.blade.php](../../../Modules/Cms/Resources/views/components/chat_widget/css/chat-widget-colors/color-orange.blade.php)
- [color-pink.blade.php](../../../Modules/Cms/Resources/views/components/chat_widget/css/chat-widget-colors/color-pink.blade.php)
- [color-purple.blade.php](../../../Modules/Cms/Resources/views/components/chat_widget/css/chat-widget-colors/color-purple.blade.php)
- [color-red.blade.php](../../../Modules/Cms/Resources/views/components/chat_widget/css/chat-widget-colors/color-red.blade.php)
- [color-yellow.blade.php](../../../Modules/Cms/Resources/views/components/chat_widget/css/chat-widget-colors/color-yellow.blade.php)
- [chat_widget-style1.blade.php](../../../Modules/Cms/Resources/views/components/chat_widget/css/chat-widget-style/chat_widget-style1.blade.php)
- [chat_widget-style1.blade.php](../../../Modules/Cms/Resources/views/components/chat_widget/js/chat_widget-style1.blade.php)
- [index.blade.php](../../../Modules/Cms/Resources/views/frontend/blogs/index.blade.php)
- [show.blade.php](../../../Modules/Cms/Resources/views/frontend/blogs/show.blade.php)
- [app.blade.php](../../../Modules/Cms/Resources/views/frontend/layouts/app.blade.php)
- [footer.blade.php](../../../Modules/Cms/Resources/views/frontend/layouts/footer.blade.php)
- [header.blade.php](../../../Modules/Cms/Resources/views/frontend/layouts/header.blade.php)
- [home_header.blade.php](../../../Modules/Cms/Resources/views/frontend/layouts/home_header.blade.php)
- [navbar.blade.php](../../../Modules/Cms/Resources/views/frontend/layouts/navbar.blade.php)
- [contact_us.blade.php](../../../Modules/Cms/Resources/views/frontend/pages/contact_us.blade.php)
- [custom_view.blade.php](../../../Modules/Cms/Resources/views/frontend/pages/custom_view.blade.php)
- [home.blade.php](../../../Modules/Cms/Resources/views/frontend/pages/home.blade.php)
- [cta.blade.php](../../../Modules/Cms/Resources/views/frontend/pages/partials/cta.blade.php)
- [faq.blade.php](../../../Modules/Cms/Resources/views/frontend/pages/partials/faq.blade.php)
- [features.blade.php](../../../Modules/Cms/Resources/views/frontend/pages/partials/features.blade.php)
- [industries.blade.php](../../../Modules/Cms/Resources/views/frontend/pages/partials/industries.blade.php)
- [statistics.blade.php](../../../Modules/Cms/Resources/views/frontend/pages/partials/statistics.blade.php)
- [testimonial.blade.php](../../../Modules/Cms/Resources/views/frontend/pages/partials/testimonial.blade.php)
- [nav.blade.php](../../../Modules/Cms/Resources/views/layouts/nav.blade.php)
- [create.blade.php](../../../Modules/Cms/Resources/views/page/create.blade.php)
- [edit.blade.php](../../../Modules/Cms/Resources/views/page/edit.blade.php)
- [index.blade.php](../../../Modules/Cms/Resources/views/page/index.blade.php)
- [features.blade.php](../../../Modules/Cms/Resources/views/page/partials/features.blade.php)
- [industries.blade.php](../../../Modules/Cms/Resources/views/page/partials/industries.blade.php)
- [add.blade.php](../../../Modules/Cms/Resources/views/page/seo/add.blade.php)
- [edit.blade.php](../../../Modules/Cms/Resources/views/page/seo/edit.blade.php)
- [show.blade.php](../../../Modules/Cms/Resources/views/page/show.blade.php)
- [index.blade.php](../../../Modules/Cms/Resources/views/settings/index.blade.php)
- [application.blade.php](../../../Modules/Cms/Resources/views/settings/partials/application.blade.php)
- [buttons.blade.php](../../../Modules/Cms/Resources/views/settings/partials/buttons.blade.php)
- [chat_widget.blade.php](../../../Modules/Cms/Resources/views/settings/partials/chat_widget.blade.php)
- [contact_us.blade.php](../../../Modules/Cms/Resources/views/settings/partials/contact_us.blade.php)
- [faqs.blade.php](../../../Modules/Cms/Resources/views/settings/partials/faqs.blade.php)
- [follow_us_on_social_media.blade.php](../../../Modules/Cms/Resources/views/settings/partials/follow_us_on_social_media.blade.php)
- [integration.blade.php](../../../Modules/Cms/Resources/views/settings/partials/integration.blade.php)
- [statistics.blade.php](../../../Modules/Cms/Resources/views/settings/partials/statistics.blade.php)

## Telas (Inertia/React) — 6

- [Index.tsx](../../../Modules/Cms/Resources/js/Pages/Admin/Content/Index.tsx)
- [Index.tsx](../../../Modules/Cms/Resources/js/Pages/Admin/SiteDetails/Index.tsx)
- [BlogPost.tsx](../../../Modules/Cms/Resources/js/Pages/Site/BlogPost.tsx)
- [Blogs.tsx](../../../Modules/Cms/Resources/js/Pages/Site/Blogs.tsx)
- [Home.tsx](../../../Modules/Cms/Resources/js/Pages/Site/Home.tsx)
- [Page.tsx](../../../Modules/Cms/Resources/js/Pages/Site/Page.tsx)

## Componentes / apoio de tela — 2

- [Editor.tsx](../../../Modules/Cms/Resources/js/Pages/Admin/Content/_components/Editor.tsx)
- [CmsAbas.tsx](../../../Modules/Cms/Resources/js/Pages/Admin/_shared/CmsAbas.tsx)

## Charters (lei da tela) — 6

- [Index.charter.md](../../../Modules/Cms/Resources/js/Pages/Admin/Content/Index.charter.md)
- [Index.charter.md](../../../Modules/Cms/Resources/js/Pages/Admin/SiteDetails/Index.charter.md)
- [BlogPost.charter.md](../../../Modules/Cms/Resources/js/Pages/Site/BlogPost.charter.md)
- [Blogs.charter.md](../../../Modules/Cms/Resources/js/Pages/Site/Blogs.charter.md)
- [Home.charter.md](../../../Modules/Cms/Resources/js/Pages/Site/Home.charter.md)
- [Page.charter.md](../../../Modules/Cms/Resources/js/Pages/Site/Page.charter.md)

## Casos (contrato UC) — 6

- [Index.casos.md](../../../Modules/Cms/Resources/js/Pages/Admin/Content/Index.casos.md)
- [Index.casos.md](../../../Modules/Cms/Resources/js/Pages/Admin/SiteDetails/Index.casos.md)
- [BlogPost.casos.md](../../../Modules/Cms/Resources/js/Pages/Site/BlogPost.casos.md)
- [Blogs.casos.md](../../../Modules/Cms/Resources/js/Pages/Site/Blogs.casos.md)
- [Home.casos.md](../../../Modules/Cms/Resources/js/Pages/Site/Home.casos.md)
- [Page.casos.md](../../../Modules/Cms/Resources/js/Pages/Site/Page.casos.md)

## Testes (Pest) — 25

- 25 em [Modules/Cms/Tests/Feature/](../../../Modules/Cms/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 39

- [.gitkeep](../../../Modules/Cms/Config/.gitkeep)
- [.gitkeep](../../../Modules/Cms/Console/.gitkeep)
- [.gitkeep](../../../Modules/Cms/Database/Migrations/.gitkeep)
- [.gitkeep](../../../Modules/Cms/Database/Seeders/.gitkeep)
- [.gitkeep](../../../Modules/Cms/Database/factories/.gitkeep)
- [.gitkeep](../../../Modules/Cms/Entities/.gitkeep)
- [.gitkeep](../../../Modules/Cms/Http/Controllers/.gitkeep)
- [.gitkeep](../../../Modules/Cms/Http/Middleware/.gitkeep)
- [.gitkeep](../../../Modules/Cms/Http/Requests/.gitkeep)
- [NewLeadGeneratedNotification.php](../../../Modules/Cms/Notifications/NewLeadGeneratedNotification.php)
- [.gitkeep](../../../Modules/Cms/Providers/.gitkeep)
- [CmsPageRepository.php](../../../Modules/Cms/Repositories/CmsPageRepository.php)
- [.gitkeep](../../../Modules/Cms/Resources/assets/.gitkeep)
- [cms.css](../../../Modules/Cms/Resources/assets/css/cms.css)
- [contact.jpg](../../../Modules/Cms/Resources/assets/img/contact.jpg)
- [default.png](../../../Modules/Cms/Resources/assets/img/default.png)
- [home.png](../../../Modules/Cms/Resources/assets/img/home.png)
- [cms.js](../../../Modules/Cms/Resources/assets/js/cms.js)
- [.gitkeep](../../../Modules/Cms/Resources/lang/.gitkeep)
- [lang.php](../../../Modules/Cms/Resources/lang/en/lang.php)
- [.gitkeep](../../../Modules/Cms/Resources/views/.gitkeep)
- [cp-chaticon.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-chaticon.png)
- [cp-close.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-close.png)
- [cp-email.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-email.png)
- [cp-instagram.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-instagram.png)
- [cp-linkedin.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-linkedin.png)
- [cp-messenger.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-messenger.png)
- [cp-skype.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-skype.png)
- [cp-telegram.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-telegram.png)
- [cp-telephone.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-telephone.png)
- [cp-twitter.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-twitter.png)
- [cp-viber.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-viber.png)
- [cp-whatsapp.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/cp-whatsapp.png)
- [main-logo.png](../../../Modules/Cms/Resources/views/components/chat_widget/img/cp-icon/main-logo.png)
- [.gitkeep](../../../Modules/Cms/Tests/.gitkeep)
- [CmsUtil.php](../../../Modules/Cms/Utils/CmsUtil.php)
- [composer.json](../../../Modules/Cms/composer.json)
- [module.json](../../../Modules/Cms/module.json)
- [SCOPE.md](../../../memory/requisitos/Cms/SCOPE.md)
