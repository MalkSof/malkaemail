@php
    $home = $urls['es'];
    $structuredData = [
        [
            '@type' => 'WebSite',
            '@id' => $home.'#website',
            'url' => $home,
            'name' => 'Malka Mail',
            'inLanguage' => ['es', 'en'],
            'publisher' => ['@id' => $home.'#organization'],
        ],
        [
            '@type' => 'Organization',
            '@id' => $home.'#organization',
            'name' => 'Malka Digital',
            'url' => $home,
            'logo' => asset('landing/icon-512.png'),
            'sameAs' => ['https://github.com/MalkSof'],
        ],
        [
            '@type' => 'SoftwareApplication',
            'name' => 'Malka Mail',
            'url' => $url,
            'description' => __('landing.description'),
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web',
            'inLanguage' => ['es', 'en'],
            'image' => asset("landing/social-{$locale}.png"),
            'license' => 'https://www.gnu.org/licenses/agpl-3.0.html',
            'publisher' => ['@id' => $home.'#organization'],
        ],
    ];
    $prices = config('malka.prices');
    $number = fn (int|float $value): string => number_format($value, is_float($value) ? 2 : 0, $locale === 'es' ? ',' : '.', $locale === 'es' ? '.' : ',');
    $mainAction = $takesRequests ? ['#access', __('landing.hero.request')] : ($canRegister ? [route('register'), __('landing.hero.register')] : null);
@endphp
<x-landing :title="__('landing.title')" :description="__('landing.description')" :$url :$urls :$locale :$structuredData cover>
        <section class="band"><div class="hero wrap">
            <div>
                <h1>{{ __('landing.hero.title') }}</h1>
                <p class="lead">{{ __('landing.hero.text') }}</p>
                <p class="actions">
                    @if ($mainAction)
                        <a class="button" href="{{ $mainAction[0] }}">{{ $mainAction[1] }}</a>
                    @endif
                    <a class="button quiet" href="{{ $sourceUrl }}">{{ __('landing.hero.self_host') }}</a>
                </p>
                <p class="from-price"><a href="#prices">{{ __('landing.hero.price', ['price' => $prices[1]['price'], 'contacts' => $prices[0]['contacts']]) }}</a></p>
            </div>

            <div class="letter" role="img" aria-label="{{ __('landing.sample.label') }}">
                <div class="sheet" aria-hidden="true">
                    <p class="from"><b>{{ __('landing.sample.from') }}</b>{{ __('landing.sample.subject') }}</p>
                    <div class="offer">{{ __('landing.sample.title') }}</div>
                    <p>{{ __('landing.sample.text') }}</p>
                    <span class="shop">{{ __('landing.sample.button') }}</span>
                </div>
                <div class="envelope" aria-hidden="true">
                    <div class="front">
                        <i></i><i></i><i></i>
                        <svg class="postmark" viewBox="0 0 230 110" fill="none" stroke="currentColor" stroke-width="2.500">
                            <circle cx="55" cy="55" r="50"/><circle cx="55" cy="55" r="33"/>
                            <path d="M112 34c14-9 24 9 38 0s24 9 38 0 24 9 38 0M112 55c14-9 24 9 38 0s24 9 38 0 24 9 38 0M112 76c14-9 24 9 38 0s24 9 38 0 24 9 38 0"/>
                            <text x="55" y="59" text-anchor="middle" fill="currentColor" stroke="none">{{ __('landing.sample.postmark') }}</text>
                        </svg>
                        <div class="stamp"><svg viewBox="0 0 24 24"><path fill="currentColor" d="M3 19V6.500L12 13l9-6.500V19h-4v-5.200l-5 3.600-5-3.600V19Z"/></svg></div>
                    </div>
                </div>
            </div>
        </div></section>

        <section id="features" class="wrap">
            <h2>{{ __('landing.features.title') }}</h2>
            <div class="features">
                @foreach (['editor', 'report'] as $feature)
                    <article class="feature {{ $feature }}">
                        <div>
                            <h3>{{ __("landing.features.{$feature}.title") }}</h3>
                            <p>{{ __("landing.features.{$feature}.text") }}</p>
                        </div>
                        <img src="/landing/{{ $feature }}-1200.webp" srcset="/landing/{{ $feature }}-720.webp 720w, /landing/{{ $feature }}-1200.webp 1200w" sizes="(min-width: 60rem) 44rem, 92vw" width="1200" height="673" loading="lazy" decoding="async" alt="{{ __("landing.features.{$feature}.alt") }}">
                    </article>
                @endforeach
                <article class="feature contacts">
                    <div>
                        <h3>{{ __('landing.features.contacts.title') }}</h3>
                        <p>{{ __('landing.features.contacts.text') }}</p>
                    </div>
                    <div class="people" aria-hidden="true">
                        <p>{{ __('landing.features.contacts.segment') }}</p>
                        @foreach (__('landing.features.contacts.people') as [$name, $city, $chosen])
                            <div @class(['chosen' => $chosen])><b>{{ mb_substr($name, 0, 1) }}</b><span>{{ $name }}</span><i>{{ $city }}</i></div>
                        @endforeach
                    </div>
                </article>
            </div>
        </section>

        <section class="care">
            <div class="wrap">
                <h2>{{ __('landing.care.title') }}</h2>
                <dl>
                    @foreach (__('landing.care.items') as [$title, $text])
                        <div>
                            <div class="stamp" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.750" stroke-linecap="round" stroke-linejoin="round">
                                    @switch($loop->index)
                                        @case(0)<path d="M3 7.500h18v11H3zM3 8l9 6.500L21 8M9 3.500h6"/>@break
                                        @case(1)<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c5 5 5 13 0 18-5-5-5-13 0-18"/>@break
                                        @case(2)<path d="M12 3l8 3v6c0 5-3.500 7.500-8 9-4.500-1.500-8-4-8-9V6zM9 9.500l6 6M15 9.500l-6 6"/>@break
                                        @case(3)<path d="M10 20l-4.500-6c-1-1.500 1-3 2.250-1.750L10 14.500V6a1.500 1.500 0 013 0v6l4.500 1c1.500.4 2 1.300 1.750 2.750L18.500 20zM11.500 1.500v1M6 4l.8.8M17 4l-.8.8"/>@break
                                    @endswitch
                                </svg>
                            </div>
                            <dt>{{ $title }}</dt><dd>{{ $text }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        <section id="prices" class="wrap">
            <h2>{{ __('landing.prices.title') }}</h2>
            <p class="lead">{{ __('landing.prices.text') }}</p>
            <div class="chooser">
                <fieldset>
                    <legend>{{ __('landing.prices.question') }}</legend>
                    @foreach ($prices as $plan)
                        <label><input type="radio" name="contacts" value="{{ $loop->index }}" @checked($loop->index === 2)>{{ $number($plan['contacts']) }}</label>
                    @endforeach
                </fieldset>
                <div class="chosen-prices">
                    @foreach ($prices as $plan)
                        <div>
                            <p class="price">{{ $plan['price'] ? 'US$ '.$number($plan['price']) : __('landing.prices.free') }} @if ($plan['price'])<small>{{ __('landing.prices.month') }}</small>@endif</p>
                            <p>{{ __('landing.prices.includes', ['contacts' => $number($plan['contacts']), 'emails' => $number($plan['emails'])]) }}</p>
                            @if ($plan['mailchimp'])
                                <p class="versus">{{ __('landing.prices.versus', ['price' => $number($plan['mailchimp'])]) }}</p>
                            @endif
                        </div>
                    @endforeach
                    @if ($mainAction)
                        <a class="button" href="{{ $mainAction[0] }}">{{ $mainAction[1] }}</a>
                    @endif
                </div>
            </div>
            <table class="prices">
                <thead>
                    <tr>
                        <th scope="col">{{ __('landing.prices.contacts') }}</th>
                        <th scope="col">{{ __('landing.prices.emails') }}</th>
                        <th scope="col">Malka Mail</th>
                        <th scope="col">Mailchimp</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($prices as $plan)
                        <tr>
                            <th scope="row"><small>{{ __('landing.prices.up_to') }}</small> {{ $number($plan['contacts']) }}</th>
                            <td>{{ $number($plan['emails']) }}</td>
                            <td><b>{{ $plan['price'] ? 'US$ '.$number($plan['price']) : __('landing.prices.free') }}</b></td>
                            <td>{{ $plan['mailchimp'] ? 'US$ '.$number($plan['mailchimp']) : __('landing.prices.free') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="note">{{ __('landing.prices.terms') }}</p>
            <p class="note">{{ __('landing.prices.source', ['date' => \Illuminate\Support\Carbon::parse(config('malka.prices_checked_at'))->locale($locale)->isoFormat('LL')]) }} <a href="https://mailchimp.com/pricing/marketing/" rel="nofollow noopener">mailchimp.com</a></p>
        </section>

        <section id="options" class="wrap">
            <h2>{{ __('landing.options.title') }}</h2>
            <div class="options">
                <div>
                    <h3>{{ __('landing.options.hosted.title') }}</h3>
                    <p>{{ __('landing.options.hosted.text') }}</p>
                    @if ($mainAction)
                        <a class="button" href="{{ $mainAction[0] }}">{{ $mainAction[1] }}</a>
                    @endif
                </div>
                <div>
                    <h3>{{ __('landing.options.own.title') }}</h3>
                    <p>{{ __('landing.options.own.text') }}</p>
                    <a class="button quiet" href="{{ $sourceUrl }}">{{ __('landing.options.own.button') }}</a>
                </div>
            </div>
        </section>

        <section id="questions" class="wrap questions">
            <h2>{{ __('landing.questions.title') }}</h2>
            <div>
                @foreach (__('landing.questions.items') as [$question, $answer])
                    <details>
                        <summary>{{ $question }}</summary>
                        <p>{{ $answer }}</p>
                    </details>
                @endforeach
            </div>
        </section>

        @if ($locale === 'es')
            <section class="wrap">
                <h2>{{ __('landing.guides.title') }}</h2>
                @include('landing.guide-list')
            </section>
        @endif

        @if ($takesRequests)
            <section id="access" class="wrap">
                <div class="card">
                    <div>
                        <h2>{{ __('landing.form.title') }}</h2>
                        <p>{{ __('landing.form.text') }}</p>
                    </div>
                    @if (session('access'))
                        <p class="done" role="status">{{ __('landing.form.done') }}</p>
                    @else
                        <form method="post" action="{{ route('access.store') }}">
                            @csrf
                            <input type="hidden" name="locale" value="{{ $locale }}">
                            @foreach (['company' => ['text', 'organization', 100], 'email' => ['email', 'email', 254]] as $field => [$type, $autocomplete, $max])
                                <label for="{{ $field }}">{{ __("landing.form.{$field}") }}</label>
                                <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field) }}" autocomplete="{{ $autocomplete }}" maxlength="{{ $max }}" required @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                                @error($field)
                                    <p class="error" id="{{ $field }}-error">{{ $message }}</p>
                                @enderror
                            @endforeach
                            <label for="message">{{ __('landing.form.message') }}</label>
                            <textarea id="message" name="message" rows="3" maxlength="1000">{{ old('message') }}</textarea>
                            <div hidden><input name="website" tabindex="-1" autocomplete="off" aria-hidden="true"></div>
                            <button class="button" type="submit">{{ __('landing.form.button') }}</button>
                            <p class="note">{{ __('landing.form.privacy') }}</p>
                        </form>
                    @endif
                </div>
            </section>
        @endif
</x-landing>
