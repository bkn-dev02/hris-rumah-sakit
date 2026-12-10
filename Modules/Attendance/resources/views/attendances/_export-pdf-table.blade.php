<table style="width: 100%; border-collapse: collapse; font-size: 12px;">
    <thead>
        <tr style="background: #1f4d3d; color: #fff;">
            <th style="border: 1px solid #cbd5e1; padding: 8px; text-align: left;">Nama Pegawai</th>
            <th style="border: 1px solid #cbd5e1; padding: 8px; text-align: left;">Posisi/Jabatan</th>
            <th style="border: 1px solid #cbd5e1; padding: 8px; text-align: left;">Departemen</th>
            <th style="border: 1px solid #cbd5e1; padding: 8px; text-align: center;">Jumlah Hadir</th>
            <th style="border: 1px solid #cbd5e1; padding: 8px; text-align: center;">Jumlah Izin</th>
            <th style="border: 1px solid #cbd5e1; padding: 8px; text-align: center;">Jumlah Cuti</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($reportRows as $row)
        <tr>
            <td style="border: 1px solid #cbd5e1; padding: 7px;">{{ $row['employee_name'] }}</td>
            <td style="border: 1px solid #cbd5e1; padding: 7px;">{{ $row['position_name'] }}</td>
            <td style="border: 1px solid #cbd5e1; padding: 7px;">{{ $row['department_name'] }}</td>
            <td style="border: 1px solid #cbd5e1; padding: 7px; text-align: center;">{{ $row['present_count'] }}</td>
            <td style="border: 1px solid #cbd5e1; padding: 7px; text-align: center;">{{ $row['permission_count'] }}</td>
            <td style="border: 1px solid #cbd5e1; padding: 7px; text-align: center;">{{ $row['leave_count'] }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="6" style="border: 1px solid #cbd5e1; padding: 16px; text-align: center; color: #64748b;">
                Tidak ada data pegawai untuk filter yang dipilih.
            </td>
        </tr>
        @endforelse
    </tbody>
</table>
