@extends('admin.app')

@section('content')
<section class="content">
    <div class="container-fluid">
        <div class="card mt-4">
            <div class="card-header bg-theme">
                <h5 class="m-0">Manual KYC Review</h5>
            </div>
            <div class="card-body">
                @if(session()->has('back_msg'))
                    <div class="alert alert-info">{{ session()->get('back_msg') }}</div>
                @endif

                @if(empty($manualEnabled))
                    <div class="alert alert-warning">Manual KYC is off. Choose <strong>Manual KYC</strong> in <a href="{{ url('admin/sitesettings') }}">Site Settings</a>, then save. DigiLocker KYC is used while that method is selected.</div>
                @else
                    <div class="alert alert-success">Manual KYC is on. Users can submit Aadhaar photos, and approval stays with admin.</div>
                @endif
                <p class="text-muted">These users submitted Aadhaar photos for manual checking. Approve only after you have checked the documents. Approval is not automatic.</p>

                @forelse($records as $record)
                    <div class="border rounded p-3 mb-3">
                        <div class="row">
                            <div class="col-md-4">
                                <strong>{{ $record->name }}</strong><br>
                                UID: {{ $record->uid }}<br>
                                Mobile: {{ $record->mobile }}<br>
                                Aadhaar: {{ $record->document_id }}<br>
                                Submitted: {{ $record->kyc_submitted_at ?: $record->updated_at }}
                                <div class="mt-2">
                                    <a href="{{ route('admin::users.edit', $record->id) }}" target="_blank">Open user</a>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div>Front</div>
                                @if($record->kyc_document_front_url)
                                    <a href="{{ $record->kyc_document_front_url }}" target="_blank">
                                        <img src="{{ $record->kyc_document_front_url }}" alt="Aadhaar front" style="max-width:100%;max-height:180px;">
                                    </a>
                                @else
                                    <span class="text-danger">Front image missing</span>
                                @endif
                            </div>
                            <div class="col-md-4">
                                <div>Back</div>
                                @if($record->kyc_document_back_url)
                                    <a href="{{ $record->kyc_document_back_url }}" target="_blank">
                                        <img src="{{ $record->kyc_document_back_url }}" alt="Aadhaar back" style="max-width:100%;max-height:180px;">
                                    </a>
                                @else
                                    <span class="text-danger">Back image missing</span>
                                @endif
                            </div>
                        </div>
                        <div class="row mt-3">
                            <div class="col-md-6">
                                <form method="post" action="{{ url('admin/kyc-manual/'.$record->id.'/approve') }}">
                                    @csrf
                                    <input type="text" name="remark" class="form-control mb-2" placeholder="Optional remark">
                                    <button class="btn btn-success btn-sm" type="submit" onclick="return confirm('Approve this KYC after checking both Aadhaar images?');">Approve KYC</button>
                                </form>
                            </div>
                            <div class="col-md-6">
                                <form method="post" action="{{ url('admin/kyc-manual/'.$record->id.'/reject') }}">
                                    @csrf
                                    <input type="text" name="remark" class="form-control mb-2" placeholder="Reason for rejection">
                                    <button class="btn btn-danger btn-sm" type="submit">Reject KYC</button>
                                </form>
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="mb-0">No manual KYC requests are waiting.</p>
                @endforelse

                {{ $records->links() }}
            </div>
        </div>
    </div>
</section>
@endsection
