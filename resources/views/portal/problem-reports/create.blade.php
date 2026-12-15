<x-layouts.app :title="__('portal.problem_report.title')">
    <div class="form-page portal-page">
        <header class="resource-heading">
            <div>
                <h1 class="resource-heading__title">{{ __('portal.problem_report.title') }}</h1>
                <p class="resource-heading__description">{{ __('portal.problem_report.intro') }}</p>
            </div>
        </header>

        <form method="POST" action="{{ route('portal.problem-reports.store') }}" class="form-page__content">
            @csrf
            <section class="form-section">
                <div class="form-section__body">
                    <div class="form-grid">
                        <label class="form-field form-grid__wide">
                            <span class="form-field__label">{{ __('portal.problem_report.subject') }}<span class="form-required">*</span></span>
                            <input name="subject" type="text" class="form-control @error('subject') is-invalid @enderror" value="{{ old('subject') }}" required maxlength="120"
                                @error('subject') aria-invalid="true" aria-describedby="problem-subject-error" @enderror>
                            @error('subject') <span id="problem-subject-error" class="form-field__error">{{ $message }}</span> @enderror
                        </label>
                        <label class="form-field form-grid__wide">
                            <span class="form-field__label">{{ __('portal.problem_report.description') }}<span class="form-required">*</span></span>
                            <textarea name="description" rows="5" class="form-control @error('description') is-invalid @enderror" required maxlength="2000"
                                aria-describedby="problem-description-help @error('description') problem-description-error @enderror"
                                @error('description') aria-invalid="true" @enderror>{{ old('description') }}</textarea>
                            <span id="problem-description-help" class="resource-data-table__secondary">{{ __('portal.problem_report.description_help') }}</span>
                            @error('description') <span id="problem-description-error" class="form-field__error">{{ $message }}</span> @enderror
                        </label>
                    </div>
                </div>
            </section>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="bi bi-send" aria-hidden="true"></i>{{ __('portal.problem_report.submit') }}</button>
            </div>
        </form>
    </div>
</x-layouts.app>
