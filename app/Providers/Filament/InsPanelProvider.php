<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Http\Middleware\FilamentAuthenticate;
use App\Http\Middleware\FilamentAuthenticateSession;
use App\Support\DashboardWidgets;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use App\Support\FilamentSidebarStyle;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class InsPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('ins')
            ->path('ins')
            ->brandName('التقسيط')
            ->brandLogo(fn () => new \Illuminate\Support\HtmlString(view('filament.system-logo')->render()))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('images/Alwaseet.png'))
            ->sidebarFullyCollapsibleOnDesktop()
            ->maxContentWidth('full')
            ->breadcrumbs(false)
            ->profile(EditProfile::class)
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(
                in: app_path('Filament/Ins/Resources'),
                for: 'App\\Filament\\Ins\\Resources',
            )
            ->discoverPages(
                in: app_path('Filament/Ins/Pages'),
                for: 'App\\Filament\\Ins\\Pages',
            )
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(
                in: app_path('Filament/Ins/Widgets'),
                for: 'App\\Filament\\Ins\\Widgets',
            )
            ->widgets(DashboardWidgets::forPanel())
            ->navigationGroups([
                NavigationGroup::make('أقساط'),
                NavigationGroup::make('خصومات ومدفوعات'),
                NavigationGroup::make('مصارف'),
                NavigationGroup::make('تقارير'),
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                FilamentAuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                FilamentAuthenticate::class,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => FilamentSidebarStyle::headEndHtml(),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => <<<'HTML'
                    <style>
                        .fi-ins-export-header-page .fi-header-actions-ctn > .fi-ac {
                            direction: ltr !important;
                            justify-content: flex-start !important;
                            gap: 1.5rem !important;
                            width: auto !important;
                            flex: 0 0 auto !important;
                        }

                        .ins-report-toolbar {
                            display: flex;
                            flex-wrap: wrap;
                            align-items: flex-start;
                            justify-content: space-between;
                            gap: 1rem;
                        }

                        .ins-report-toolbar__filters {
                            flex: 1 1 auto;
                            min-width: 280px;
                            max-width: 520px;
                        }

                        .ins-report-toolbar__filters--branch {
                            max-width: 360px;
                        }

                        .ins-report-toolbar__filters--wide {
                            max-width: 720px;
                        }

                        .ins-report-toolbar__exports {
                            display: flex;
                            flex-wrap: nowrap;
                            align-items: center;
                            gap: 0.25rem;
                            direction: ltr;
                        }

                        .ins-compact-exports {
                            display: flex;
                            flex-wrap: nowrap;
                            align-items: center;
                            gap: 0.25rem;
                            direction: ltr;
                        }

                        .ins-contract-print-actions,
                        .ins-contract-print-actions .fi-ac {
                            display: flex;
                            flex-wrap: nowrap;
                            align-items: flex-end;
                            align-self: end;
                            gap: 0.35rem;
                        }

                        .ins-contract-print-actions {
                            padding-bottom: 0.15rem;
                        }

                        .ins-contract-adjustments {
                            margin-top: 1.35rem;
                            padding: 0.65rem 0.75rem;
                            border-top: 1px dashed rgb(209 213 219);
                            border-radius: 0.75rem;
                            width: 100%;
                            background: rgb(249 250 251 / 0.65);
                        }

                        .ins-contract-adjustments-block {
                            display: flex;
                            flex-direction: column;
                            gap: 0.45rem;
                            width: 100%;
                        }

                        .ins-contract-adjustment-row {
                            display: flex;
                            align-items: center;
                            flex-wrap: wrap;
                            gap: 0.65rem 1.5rem;
                            width: 100%;
                            padding: 0.55rem 0.7rem;
                            border-radius: 0.55rem;
                        }

                        .ins-contract-adjustment-row--surplus {
                            background: rgb(255 251 235 / 0.9);
                        }

                        .ins-contract-adjustment-row--return {
                            background: rgb(239 246 255 / 0.9);
                        }

                        .ins-contract-adjustments .fi-in-entry {
                            width: 100%;
                        }

                        .ins-contract-adjustments .fi-in-entry-content-col,
                        .ins-contract-adjustments .fi-in-entry-content-ctn,
                        .ins-contract-adjustments .fi-in-entry-content {
                            width: 100%;
                        }

                        .ins-contract-adjustment-item {
                            display: inline-flex;
                            align-items: center;
                            gap: 0.35rem;
                            flex: 0 0 auto;
                            border: 0;
                            background: transparent;
                            padding: 0;
                            cursor: pointer;
                            font: inherit;
                            white-space: nowrap;
                        }

                        .ins-contract-adjustment-item__label {
                            font-weight: 600;
                        }

                        .ins-contract-adjustment-item__value {
                            font-weight: 700;
                            font-variant-numeric: tabular-nums;
                            text-decoration: underline;
                            text-underline-offset: 3px;
                        }

                        .ins-contract-adjustment-item--surplus,
                        .ins-contract-adjustment-item--surplus .ins-contract-adjustment-item__value {
                            color: rgb(180 83 9);
                        }

                        .ins-contract-adjustment-item--return,
                        .ins-contract-adjustment-item--return .ins-contract-adjustment-item__value {
                            color: rgb(29 78 216);
                        }

                        .ins-contract-adjustment-item:hover {
                            opacity: 0.82;
                        }

                        .dark .ins-contract-adjustments {
                            border-top-color: rgb(75 85 99);
                            background: rgb(17 24 39 / 0.35);
                        }

                        .dark .ins-contract-adjustment-row--surplus {
                            background: rgb(69 26 3 / 0.32);
                        }

                        .dark .ins-contract-adjustment-row--return {
                            background: rgb(23 37 84 / 0.32);
                        }

                        .dark .ins-contract-adjustment-item--surplus,
                        .dark .ins-contract-adjustment-item--surplus .ins-contract-adjustment-item__value {
                            color: rgb(251 191 36);
                        }

                        .dark .ins-contract-adjustment-item--return,
                        .dark .ins-contract-adjustment-item--return .ins-contract-adjustment-item__value {
                            color: rgb(147 197 253);
                        }

                        .ins-contract-customer-hint {
                            margin-top: 0.85rem;
                            padding: 0.7rem 0.85rem;
                            border: 1px dashed rgb(209 213 219);
                            border-radius: 0.65rem;
                            background: rgb(249 250 251);
                            color: rgb(75 85 99);
                            font-size: 0.925rem;
                            line-height: 1.6;
                        }

                        .ins-contract-customer-hint + .ins-contract-customer-hint {
                            margin-top: 0.45rem;
                        }

                        .ins-contract-customer-hint--active strong {
                            color: rgb(4 120 87);
                            font-weight: 700;
                        }

                        .ins-contract-customer-hint--archive strong {
                            color: rgb(29 78 216);
                            font-weight: 700;
                        }

                        .ins-contract-customer-hint__link {
                            display: inline;
                            margin: 0;
                            padding: 0;
                            border: 0;
                            background: transparent;
                            cursor: pointer;
                            font: inherit;
                            text-decoration: underline;
                            text-underline-offset: 0.15em;
                        }

                        .ins-contract-customer-hint__link:hover strong,
                        .ins-contract-customer-hint__link:focus-visible strong {
                            color: rgb(30 64 175);
                        }

                        .ins-contract-customer-hint--active .ins-contract-customer-hint__link:hover strong,
                        .ins-contract-customer-hint--active .ins-contract-customer-hint__link:focus-visible strong {
                            color: rgb(4 120 87);
                        }

                        .dark .ins-contract-customer-hint {
                            border-color: rgb(75 85 99);
                            background: rgb(31 41 55);
                            color: rgb(209 213 219);
                        }

                        .dark .ins-contract-customer-hint--active strong {
                            color: rgb(110 231 183);
                        }

                        .dark .ins-contract-customer-hint--archive strong {
                            color: rgb(147 197 253);
                        }

                        .dark .ins-contract-customer-hint__link:hover strong,
                        .dark .ins-contract-customer-hint__link:focus-visible strong {
                            color: rgb(191 219 254);
                        }

                        .dark .ins-contract-customer-hint--active .ins-contract-customer-hint__link:hover strong,
                        .dark .ins-contract-customer-hint--active .ins-contract-customer-hint__link:focus-visible strong {
                            color: rgb(110 231 183);
                        }

                        .ins-contract-deductions-summary {
                            display: flex;
                            flex-wrap: wrap;
                            align-items: stretch;
                            gap: 0.45rem;
                        }

                        .ins-contract-deductions-summary__chip {
                            display: inline-flex;
                            align-items: center;
                            gap: 0.4rem;
                            min-width: 6.75rem;
                            padding: 0.45rem 0.75rem;
                            border-radius: 0.55rem;
                            border: 1px solid transparent;
                            font-size: 0.8125rem;
                            line-height: 1.2;
                            white-space: nowrap;
                        }

                        .ins-contract-deductions-summary__label {
                            font-weight: 600;
                        }

                        .ins-contract-deductions-summary__value {
                            font-weight: 800;
                            font-variant-numeric: tabular-nums;
                            font-size: 0.95rem;
                        }

                        .ins-contract-deductions-summary__chip--total {
                            background: rgb(239 246 255);
                            border-color: rgb(147 197 253);
                            color: rgb(29 78 216);
                        }

                        .ins-contract-deductions-summary__chip--collected {
                            background: rgb(236 253 245);
                            border-color: rgb(110 231 183);
                            color: rgb(4 120 87);
                        }

                        .ins-contract-deductions-summary__chip--remaining {
                            background: rgb(254 242 242);
                            border-color: rgb(252 165 165);
                            color: rgb(185 28 28);
                        }

                        .ins-contract-deductions-summary__chip--late {
                            background: rgb(255 247 237);
                            border-color: rgb(253 186 116);
                            color: rgb(194 65 12);
                        }

                        .dark .ins-contract-deductions-summary__chip--total {
                            background: rgb(23 37 84 / 0.55);
                            border-color: rgb(59 130 246 / 0.55);
                            color: rgb(147 197 253);
                        }

                        .dark .ins-contract-deductions-summary__chip--collected {
                            background: rgb(6 78 59 / 0.45);
                            border-color: rgb(52 211 153 / 0.45);
                            color: rgb(110 231 183);
                        }

                        .dark .ins-contract-deductions-summary__chip--remaining {
                            background: rgb(127 29 29 / 0.4);
                            border-color: rgb(248 113 113 / 0.45);
                            color: rgb(252 165 165);
                        }

                        .dark .ins-contract-deductions-summary__chip--late {
                            background: rgb(124 45 18 / 0.4);
                            border-color: rgb(251 146 60 / 0.5);
                            color: rgb(253 186 116);
                        }
                    </style>
                HTML,
            );
    }
}
