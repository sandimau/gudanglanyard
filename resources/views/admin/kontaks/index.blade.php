@extends('layouts.app')

@section('title')
    Data Kontaks
@endsection

@section('content')
    <div class="bg-light rounded">
        <div class="card">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="card-title">Kontaks</h5>
                    </div>
                    @can('kontak_create')
                        <a href="{{ route('kontaks.create') }}" class="btn btn-primary">Add kontaks</a>
                    @endcan
                </div>
            </div>
            <div class="card-body">
                @include('layouts.includes.messages')
                <div class="table-responsive">
                    <table class="table table-striped" id="myTable">
                        <thead>
                            <tr>
                                <th scope="col">nama</th>
                                <th scope="col">cabang</th>
                                <th scope="col">perusahaan</th>
                                <th scope="col">No Telp</th>
                                <th scope="col">Lama Gabung(bln)</th>
                                <th scope="col">Order Terakhir(bln)</th>
                                <th scope="col">Total Omzet</th>
                                <th scope="col">Omzet/Bln</th>
                                <th scope="col">Jenis</th>
                                <th scope="col">Status Konsumen</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($kontaks as $kontak)
                                <tr>
                                    <td><a href="{{ route('kontaks.show',$kontak->id) }}">{{ $kontak->nama }}</a></td>
                                    <td>{{ $kontak->cabang->nama ?? '-' }}</td>
                                    <td>{{ $kontak->perusahaan }}</td>
                                    <td>{{ $kontak->noTelp }}</td>
                                    <td>{{ $kontak->bergabung }}</td>
                                    <td>{{ $kontak->lastOrder }}</td>
                                    <td>{{ number_format($kontak->allOmzet) }}</td>
                                    <td>{{ number_format($kontak->monthOmzet) }}</td>
                                    <td>{!! html_entity_decode($kontak->jenis) !!}</td>
                                    <td>
                                        @if ($kontak->is_blacklisted)
                                            <span class="badge bg-danger">BLACKLIST</span>
                                        @elseif ($kontak->konsumen)
                                            <span class="badge bg-success">Aktif</span>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>
                                        @can('kontak_edit')
                                            @if (($kontak->konsumen || $kontak->is_blacklisted) && can_edit_cabang_record($kontak->cabang_id))
                                                <form method="POST" action="{{ route('kontaks.blacklist', $kontak->id) }}">
                                                    @csrf
                                                    @method('patch')
                                                    <input type="hidden" name="is_blacklisted" value="{{ $kontak->is_blacklisted ? 0 : 1 }}">
                                                    <button type="submit" class="btn btn-sm {{ $kontak->is_blacklisted ? 'btn-success' : 'btn-danger' }}">
                                                        {{ $kontak->is_blacklisted ? 'Buka Blacklist' : 'Blacklist' }}
                                                    </button>
                                                </form>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('after-scripts')
    <script>
        let table = new DataTable('#myTable');
    </script>
@endpush
