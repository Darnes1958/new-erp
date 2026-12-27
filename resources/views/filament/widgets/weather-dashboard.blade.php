<x-filament-widgets::widget>
    <section class="fi-weather-dashboard" dir="rtl">
        <div class="fi-weather-dashboard__header">
            <div>
                <h2 class="fi-weather-dashboard__title">أحوال الطقس</h2>
                @if ($weather['status'] === 'ok')
                    <p class="fi-weather-dashboard__muted">
                        {{ implode('، ', array_filter([$weather['location']['name'], $weather['location']['country']])) }}
                    </p>
                @endif
            </div>

            <a href="{{ $profileUrl }}" class="fi-weather-dashboard__link">
                {{ $city === '' ? 'إدخال المدينة' : 'تغيير المدينة' }}
            </a>
        </div>

        @if ($weather['status'] === 'missing')
            <p class="fi-weather-dashboard__message">
                يرجى إدخال مدينتك في الملف الشخصي لعرض أحوال الطقس.
            </p>
        @elseif ($weather['status'] === 'not_found')
            <p class="fi-weather-dashboard__message">
                لم يتم العثور على المدينة «{{ $city }}». يرجى مراجعة اسم المدينة في الملف الشخصي، ويمكنك إضافة اسم الدولة بعد فاصلة.
            </p>
        @elseif ($weather['status'] === 'error')
            <p class="fi-weather-dashboard__message">
                تعذر جلب أحوال الطقس للمدينة «{{ $city }}» حالياً. يرجى المحاولة مرة أخرى لاحقاً.
            </p>
        @else
            <div class="fi-weather-dashboard__content">
                <div class="fi-weather-dashboard__summary">
                    <span class="fi-weather-dashboard__temperature" dir="ltr">{{ number_format((float) $weather['current']['temperature_2m'], 1) }}°C</span>
                    <span>{{ $weather['description'] }}</span>
                </div>

                <dl class="fi-weather-dashboard__details">
                    @if (isset($weather['current']['apparent_temperature']))
                        <div>
                            <dt class="fi-weather-dashboard__muted">المحسوسة</dt>
                            <dd><span dir="ltr">{{ number_format((float) $weather['current']['apparent_temperature'], 1) }}°C</span></dd>
                        </div>
                    @endif
                    @if (isset($weather['current']['relative_humidity_2m']))
                        <div>
                            <dt class="fi-weather-dashboard__muted">الرطوبة</dt>
                            <dd><span dir="ltr">{{ $weather['current']['relative_humidity_2m'] }}%</span></dd>
                        </div>
                    @endif
                    @if (isset($weather['current']['wind_speed_10m']))
                        <div>
                            <dt class="fi-weather-dashboard__muted">سرعة الرياح</dt>
                            <dd>{{ number_format((float) $weather['current']['wind_speed_10m'], 1) }} كم/ساعة</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <p class="fi-weather-dashboard__source fi-weather-dashboard__muted">
                المصدر: <a href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer" style="text-decoration: underline;">Open-Meteo</a>
            </p>
        @endif

        <style>
            .fi-weather-dashboard {
                --weather-text: #111827;
                --weather-muted: #6b7280;
                padding: 1.25rem 1.5rem;
                border: 1px solid #e5e7eb;
                border-radius: 1rem;
                background: #fff;
                color: var(--weather-text);
                box-shadow: 0 1px 2px rgb(0 0 0 / 0.05);
                text-align: start;
            }
            .dark .fi-weather-dashboard {
                --weather-text: #f9fafb;
                --weather-muted: #d1d5db;
                border-color: #374151;
                background: #111827;
            }
            .fi-weather-dashboard__header,
            .fi-weather-dashboard__content,
            .fi-weather-dashboard__summary,
            .fi-weather-dashboard__details {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 0.75rem 2.5rem;
            }
            .fi-weather-dashboard__header { justify-content: space-between; }
            .fi-weather-dashboard__title { font-size: 1rem; font-weight: 600; }
            .fi-weather-dashboard__muted { color: var(--weather-muted); font-size: 0.875rem; margin-top: 0.25rem; }
            .fi-weather-dashboard__link {
                color: rgb(var(--primary-600, 217 119 6));
                font-size: 0.875rem;
                font-weight: 500;
                text-decoration: underline;
            }
            .dark .fi-weather-dashboard__link { color: rgb(var(--primary-400, 251 191 36)); }
            .fi-weather-dashboard__content { margin-top: 1rem; gap: 1rem 3rem; }
            .fi-weather-dashboard__summary { gap: 0.75rem; font-size: 0.875rem; font-weight: 500; }
            .fi-weather-dashboard__temperature { font-size: 1.875rem; line-height: 1.2; font-weight: 700; }
            .fi-weather-dashboard__details { font-size: 0.875rem; }
            .fi-weather-dashboard__details dd { margin-top: 0.25rem; font-weight: 500; }
            .fi-weather-dashboard__message { margin-top: 0.75rem; font-size: 0.875rem; }
            .fi-weather-dashboard__source { margin-top: 1rem; font-size: 0.75rem; }
            @media (max-width: 640px) {
                .fi-weather-dashboard { padding: 1rem; }
                .fi-weather-dashboard__details { gap: 0.75rem 1.5rem; }
            }
        </style>
    </section>
</x-filament-widgets::widget>
