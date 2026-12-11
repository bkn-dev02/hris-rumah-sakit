@extends('shared::layouts.app')

@section('title', 'Tambah Employee')

@section('content')
@php
$initialStep = 1;

if ($errors->hasAny([
    'user_id', 'employee_number', 'gender', 'employment_status_id', 'hire_date',
    'place_of_birth', 'profession', 'national_id_number', 'address', 'marital_status',
    'education_level', 'education_major', 'photo',
])) {
    $initialStep = 1;
} elseif ($errors->hasAny(['department_id', 'position_id', 'start_date', 'is_temporary', 'notes'])) {
    $initialStep = 2;
} elseif ($errors->has('attendance_location_id')) {
    $initialStep = 3;
}
@endphp
<div class="max-w-7xl mx-auto px-6 py-8">
    <div class="flex items-center gap-4">
        <a href="{{ route('master.employees.index') }}" class="w-10 h-10 flex items-center justify-center rounded-full bg-[#1f4d3d] hover:bg-[#173f34] transition duration-200 translate-x-0 hover:-translate-x-1">
            <i class="fa fa-arrow-left text-md text-[#edf5ee]"></i>
        </a>
        <h1 class="text-lg font-bold text-[#1f4d3d]">Tambah Karyawan</h1>
    </div>

    <div class="my-6" data-employee-wizard data-initial-step="{{ $initialStep }}">
        <div class="mb-4 grid grid-cols-3 gap-3 text-xs font-medium" role="group" aria-label="Progres pengisian karyawan">
            @foreach([1 => 'Informasi Pribadi', 2 => 'Penempatan', 3 => 'Lokasi Absensi'] as $step => $label)
            <div data-step-indicator="{{ $step }}" aria-current="false" class="rounded-lg bg-slate-100 px-3 py-2 text-center text-slate-500">
                {{ $step }}. {{ $label }}
            </div>
            @endforeach
        </div>

        <form method="POST" action="{{ route('master.employees.store') }}" enctype="multipart/form-data" novalidate class="bg-white shadow-md p-6 rounded-lg">
            @csrf
            @php($isCreate = true)
            @include('master::employees._form')
        </form>
    </div>
</div>

<script>
    (function () {
        const wizard = document.querySelector('[data-employee-wizard]');

        if (!wizard) {
            return;
        }

        const form = wizard.querySelector('form');
        const sections = Array.from(form.querySelectorAll('[data-employee-step]'));
        const indicators = Array.from(wizard.querySelectorAll('[data-step-indicator]'));
        const previousButtons = Array.from(form.querySelectorAll('[data-step-previous]'));
        const nextButtons = Array.from(form.querySelectorAll('[data-step-next]'));
        let currentStep = 1;

        const showStep = function (step) {
            currentStep = step;

            sections.forEach(function (section) {
                const isCurrent = Number(section.dataset.employeeStep) === step;
                section.classList.toggle('hidden', !isCurrent);
                section.setAttribute('aria-hidden', isCurrent ? 'false' : 'true');
            });

            indicators.forEach(function (indicator) {
                const isCurrent = Number(indicator.dataset.stepIndicator) === step;
                indicator.setAttribute('aria-current', isCurrent ? 'step' : 'false');
                indicator.classList.toggle('bg-[#1f4d3d]', isCurrent);
                indicator.classList.toggle('text-white', isCurrent);
                indicator.classList.toggle('bg-slate-100', !isCurrent);
                indicator.classList.toggle('text-slate-500', !isCurrent);
            });

        };

        const firstInvalidField = function (section) {
            return Array.from(section.querySelectorAll('input, select, textarea'))
                .find(function (field) {
                    return !field.disabled && !field.checkValidity();
                });
        };

        nextButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                const invalidField = firstInvalidField(sections[currentStep - 1]);

                if (invalidField) {
                    invalidField.reportValidity();
                    invalidField.focus();
                    return;
                }

                showStep(currentStep + 1);
            });
        });

        previousButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                showStep(currentStep - 1);
            });
        });

        form.addEventListener('submit', function (event) {
            if (currentStep !== sections.length) {
                event.preventDefault();
                const invalidField = firstInvalidField(sections[currentStep - 1]);

                if (invalidField) {
                    invalidField.reportValidity();
                    invalidField.focus();
                    return;
                }

                showStep(currentStep + 1);
                return;
            }

            for (const section of sections) {
                const invalidField = firstInvalidField(section);

                if (invalidField) {
                    event.preventDefault();
                    showStep(Number(section.dataset.employeeStep));
                    requestAnimationFrame(function () {
                        invalidField.reportValidity();
                        invalidField.focus();
                    });
                    return;
                }
            }
        });

        showStep(Number(wizard.dataset.initialStep) || 1);
    })();
</script>
@endsection