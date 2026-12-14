@php $isEdit = isset($employee); @endphp
@php $selectedUser = $users->firstWhere('id', old('user_id', $employee->user_id ?? null)); @endphp
@php
$educationLevels = ['SMP', 'SMA/SMK', 'D1', 'D2', 'D3', 'D4', 'S1', 'S2', 'S3'];
$currentEducation = old('education_level', $employee->education_level ?? '');
$inputClass = 'w-full rounded-lg border border-[#dfeee1] py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]';
$readonlyClass = 'w-full rounded-lg border border-[#dfeee1] bg-slate-50 py-2 px-3 text-sm';
$labelClass = 'mb-1 block text-sm font-medium text-[#1f4d3d]';
@endphp

<div class="{{ ($isCreate ?? false) ? 'space-y-5' : 'grid grid-cols-1 gap-5 md:grid-cols-3' }}">
    @if($isCreate ?? false)
    <section data-employee-step="1" aria-labelledby="employee-step-1-title">
        <h2 id="employee-step-1-title" class="mb-4 text-base font-semibold text-[#1f4d3d]">Sesi 1: Informasi Pribadi</h2>
        <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
            @endif

            {{-- Baris 1: Akun User, Nama Lengkap, NIK --}}
            <div>
                <label class="{{ $labelClass }}">Akun User <span class="text-red-500">*</span></label>
                <select id="employee-user" name="user_id" required class="{{ $inputClass }}">
                    <option value="">-- Pilih Akun User --</option>
                    @foreach($users as $user)
                    <option
                        value="{{ $user->id }}"
                        data-name="{{ $user->name }}"
                        data-date-of-birth="{{ $user->date_of_birth?->toDateString() }}"
                        data-phone="{{ $user->phone }}"
                        @selected(old('user_id', $employee->user_id ?? null) == $user->id)>
                        {{ $user->username }} ({{ $user->email }})
                    </option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-400">Hanya akun yang belum terhubung ke Employee lain.</p>
                @error('user_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="{{ $labelClass }}">Nama Lengkap</label>
                <input id="employee-profile-name" type="text" value="{{ $selectedUser?->name ?? '' }}" readonly class="{{ $readonlyClass }}">
            </div>

            <div>
                <label class="{{ $labelClass }}">NIK <span class="text-xs font-normal text-slate-400">(Opsional)</span></label>
                <input type="text" name="national_id_number" value="{{ old('national_id_number', $employee->national_id_number ?? '') }}" class="{{ $inputClass }}">
                @error('national_id_number') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            {{-- Baris 2: NIP, Tanggal Bergabung, Status Kepegawaian --}}
            <div>
                <label class="{{ $labelClass }}">Nomor Induk Pegawai <span class="text-red-500">*</span></label>
                <input type="text" name="employee_number" required value="{{ old('employee_number', $employee->employee_number ?? '') }}" class="{{ $inputClass }}">
                @error('employee_number') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="{{ $labelClass }}">Tanggal Bergabung <span class="text-red-500">*</span></label>
                <input type="date" name="hire_date" required value="{{ old('hire_date', $employee->hire_date?->toDateString() ?? '') }}" class="{{ $inputClass }}">
                @error('hire_date') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="{{ $labelClass }}">Status Kepegawaian <span class="text-red-500">*</span></label>
                <select name="employment_status_id" required class="{{ $inputClass }}">
                    <option value="">-- Pilih Status --</option>
                    @foreach($employmentStatuses as $status)
                    <option value="{{ $status->id }}" @selected(old('employment_status_id', $employee->employment_status_id ?? null) == $status->id)>
                        {{ $status->name }}
                    </option>
                    @endforeach
                </select>
                @error('employment_status_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            {{-- Baris 3: Tempat Lahir, Tanggal Lahir, Jenis Kelamin --}}
            <div>
                <label class="{{ $labelClass }}">Tempat Lahir <span class="text-red-500">*</span></label>
                <input type="text" name="place_of_birth" required value="{{ old('place_of_birth', $employee->place_of_birth ?? '') }}" class="{{ $inputClass }}">
                @error('place_of_birth') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="{{ $labelClass }}">Tanggal Lahir</label>
                <input id="employee-profile-date-of-birth" type="date" value="{{ $selectedUser?->date_of_birth?->toDateString() ?? '' }}" readonly class="{{ $readonlyClass }}">
            </div>

            <div>
                <label class="{{ $labelClass }}">Jenis Kelamin <span class="text-red-500">*</span></label>
                <select name="gender" required class="{{ $inputClass }}">
                    <option value="">-- Pilih --</option>
                    <option value="male" @selected(old('gender', $employee->gender ?? '') === 'male')>Laki-laki</option>
                    <option value="female" @selected(old('gender', $employee->gender ?? '') === 'female')>Perempuan</option>
                </select>
                @error('gender') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            {{-- Baris 4: Pendidikan Terakhir, Jurusan, Profesi --}}
            <div>
                <label class="{{ $labelClass }}">Pendidikan Terakhir <span class="text-xs font-normal text-slate-400">(Opsional)</span></label>
                <select name="education_level" class="{{ $inputClass }}">
                    <option value="">-- Pilih --</option>
                    @foreach($educationLevels as $level)
                    <option value="{{ $level }}" @selected($currentEducation===$level)>{{ $level }}</option>
                    @endforeach
                    @if($currentEducation && ! in_array($currentEducation, $educationLevels, true))
                    <option value="{{ $currentEducation }}" selected>{{ $currentEducation }}</option>
                    @endif
                </select>
                @error('education_level') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="{{ $labelClass }}">Jurusan <span class="text-xs font-normal text-slate-400">(Opsional)</span></label>
                <input type="text" name="education_major" value="{{ old('education_major', $employee->education_major ?? '') }}" class="{{ $inputClass }}">
                @error('education_major') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="{{ $labelClass }}">Profesi <span class="text-xs font-normal text-slate-400">(Opsional)</span></label>
                <input type="text" name="profession" value="{{ old('profession', $employee->profession ?? '') }}" placeholder="mis. Dokter, Perawat, dst" class="{{ $inputClass }}">
                @error('profession') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            {{-- Baris 5: Status Pernikahan, Alamat (2 kolom) --}}
            <div>
                <label class="{{ $labelClass }}">Status Pernikahan <span class="text-red-500">*</span></label>
                <select name="marital_status" required class="{{ $inputClass }}">
                    <option value="">-- Pilih --</option>
                    @foreach(['single' => 'Belum Menikah', 'married' => 'Menikah', 'divorced' => 'Cerai', 'widowed' => 'Janda/Duda'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('marital_status', $employee->marital_status ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('marital_status') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="md:col-span-2">
                <label class="{{ $labelClass }}">Alamat <span class="text-xs font-normal text-slate-400">(Opsional)</span></label>
                <textarea name="address" rows="2" class="{{ $inputClass }}">{{ old('address', $employee->address ?? '') }}</textarea>
                @error('address') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            {{-- Baris 6: Telepon (dari akun) + status aktif --}}
            <div>
                <label class="{{ $labelClass }}">Telepon</label>
                <input id="employee-profile-phone" type="text" value="{{ $selectedUser?->phone ?? '' }}" readonly class="{{ $readonlyClass }}">
            </div>

            <div class="flex items-center gap-2 md:col-span-2 md:pt-6">
                <input type="checkbox" name="is_active" value="1" id="is_active"
                    @checked(old('is_active', $employee->is_active ?? true))
                class="h-4 w-4 rounded border-slate-300 text-[#2a684f] focus:ring-[#dfeee1]">
                <label for="is_active" class="text-sm text-[#1f4d3d]">Employee aktif</label>
            </div>

            <script>
                document.getElementById('employee-user')?.addEventListener('change', function() {
                    const option = this.options[this.selectedIndex];

                    document.getElementById('employee-profile-name').value = option.dataset.name || '';
                    document.getElementById('employee-profile-date-of-birth').value = option.dataset.dateOfBirth || '';
                    document.getElementById('employee-profile-phone').value = option.dataset.phone || '';
                });
            </script>

            @if($isCreate ?? false)
        </div>

        <div class="mt-6 flex justify-end gap-3">
            <a href="{{ route('master.employees.index') }}"
                class="rounded-full border border-[#dfeee1] px-5 py-2 text-sm font-medium text-[#1f4d3d] hover:bg-[#edf5ee]">
                Batal
            </a>
            <button type="button" data-step-next
                class="rounded-full bg-[#1f4d3d] px-5 py-2 text-sm font-medium text-white hover:bg-[#173f34]">
                Lanjutkan
            </button>
        </div>
    </section>

    <section data-employee-step="2" aria-labelledby="employee-step-2-title">
        <h2 id="employee-step-2-title" class="mb-4 text-base font-semibold text-[#1f4d3d]">Sesi 2: Penempatan</h2>
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            @endif

            @if($isCreate ?? false)
            <div>
                <label class="mb-1 block text-sm font-medium text-[#1f4d3d]">Department</label>
                <select name="department_id" required class="w-full rounded-lg border border-[#dfeee1] py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                    <option value="">-- Pilih Department --</option>
                    @foreach($departments as $department)
                    <option value="{{ $department->id }}" @selected(old('department_id')==$department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
                @error('department_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium text-[#1f4d3d]">Posisi</label>
                <select name="position_id" required class="w-full rounded-lg border border-[#dfeee1] py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                    <option value="">-- Pilih Posisi --</option>
                    @foreach($positions as $position)
                    <option value="{{ $position->id }}" @selected(old('position_id')==$position->id)>{{ $position->name }} (Level {{ $position->level }})</option>
                    @endforeach
                </select>
                @error('position_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium text-[#1f4d3d]">Tanggal Mulai Penempatan</label>
                <input type="date" name="start_date" required value="{{ old('start_date', old('hire_date', now()->toDateString())) }}"
                    class="w-full rounded-lg border border-[#dfeee1] py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                @error('start_date') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_temporary" value="1" id="initial_is_temporary" @checked(old('is_temporary'))
                    class="h-4 w-4 rounded border-slate-300 text-[#1f4d3d] focus:ring-[#dfeee1]">
                <label for="initial_is_temporary" class="text-sm text-[#1f4d3d]">Penempatan sementara</label>
            </div>

            <div class="sm:col-span-2">
                <label class="mb-1 block text-sm font-medium text-[#1f4d3d]">Catatan Penempatan</label>
                <textarea name="notes" rows="2" class="w-full rounded-lg border border-[#dfeee1] py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">{{ old('notes') }}</textarea>
                @error('notes') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

        </div>
        <div class="mt-6 flex justify-end gap-3">
            <a href="{{ route('master.employees.index') }}" class="rounded-full border border-[#dfeee1] px-5 py-2 text-sm font-medium text-[#1f4d3d] hover:bg-[#edf5ee]">Batal</a>
            <button type="button" data-step-previous class="rounded-full border border-[#dfeee1] px-5 py-2 text-sm font-medium text-[#1f4d3d] hover:bg-[#edf5ee]">
                Kembali
            </button>
            <button type="button" data-step-next class="rounded-full bg-[#1f4d3d] px-5 py-2 text-sm font-medium text-white hover:bg-[#173f34]">
                Lanjutkan
            </button>
        </div>
    </section>

    <section data-employee-step="3" aria-labelledby="employee-step-3-title">
        <h2 id="employee-step-3-title" class="mb-4 text-base font-semibold text-[#1f4d3d]">Sesi 3: Lokasi Absensi</h2>
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="mb-1 block text-sm font-medium text-[#1f4d3d]">Lokasi Absensi</label>
                <select name="attendance_location_id" required class="w-full rounded-lg border border-[#dfeee1] py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                    <option value="">-- Pilih Lokasi Absensi --</option>
                    @foreach($attendanceLocations as $location)
                    <option value="{{ $location->id }}" @selected(old('attendance_location_id')==$location->id)>{{ $location->name }}</option>
                    @endforeach
                </select>
                @error('attendance_location_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="mt-6 flex justify-end gap-3">
            <a href="{{ route('master.employees.index') }}" class="rounded-full border border-[#dfeee1] px-5 py-2 text-sm font-medium text-[#1f4d3d] hover:bg-[#edf5ee]">Batal</a>
            <button type="button" data-step-previous class="rounded-full border border-[#dfeee1] px-5 py-2 text-sm font-medium text-[#1f4d3d] hover:bg-[#edf5ee]">
                Kembali
            </button>
            <button type="submit" data-step-submit class="rounded-full bg-[#1f4d3d] px-5 py-2 text-sm font-medium text-white hover:bg-[#173f34]">
                Simpan Karyawan
            </button>
        </div>
    </section>
    @endif

    @if($isCreate ?? false)
</div>
@endif
</div>