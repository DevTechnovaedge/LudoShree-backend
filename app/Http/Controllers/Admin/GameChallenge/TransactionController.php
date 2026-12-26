<?php

namespace App\Http\Controllers\Admin\GameChallenge;

use App\Http\Controllers\Controller;
use App\Models\GameChallenge\GameChallenge;
use App\Models\GameChallenge\Transaction;
use App\Models\User;
use App\Services\AdminDashboardStatsService;
use App\Support\AdminSearch;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    # Global 
    public $index_view                  =   "admin.pages.transactions.index";
    public $create_or_edit_view         =   "admin.pages.transactions.single";

    public $index_route                 =   "admin::transactions.index";

    public $permission_key              =   "transactions";
    public $table_name                  =   "transactions";
    public $folder_name                 =   "transactions";

    # Consturct

    protected $shared_data;

    public function __construct()
    {
        $this->shared_data          =   (object) [
            'page_title'        => "Transaction",
            'index_route'       => $this->index_route,
            'create_route'      => "admin::transactions.create",
            'edit_route'        => "admin::transactions.edit",
            'store_route'       => "admin::transactions.store",
            'destroy_route'     => "admin::transactions.destroy",
            'permission_key'    => $this->permission_key,
        ];
        view()->share('shared_data', $this->shared_data);
    }
    # End Consturct

    # ==> Model 
    public function eloquentModel()
    {
        return  new Transaction();
    }
    # ==> !Model 

    # End Global 

    /**
     * Pause or resume new withdrawal requests. Pausing needs a remark, which
     * users see in the app. Pending requests are not changed.
     */
    public function withdrawalAvailability(Request $request, \App\Services\WithdrawalAvailability $availability)
    {
        $this->authorize('permissions', [$this->permission_key, 'edit']);

        $action = (string) $request->input('action');
        $back = redirect('admin/transactions?filter=pending-withdrawals');

        if ($action === 'pause' || $action === 'update-message') {
            $remark = (string) $request->input('remark', '');
            if (! $availability->remarkIsUsable($remark)) {
                return $back->withInput()->withErrors(['remark' => 'Write the message users will see. It must be 3 to 300 characters. Withdrawals were not turned off.']);
            }
            $availability->pause($remark);

            $saved = $availability->closedMessage();

            return $back->with('back_msg', $action === 'pause'
                ? 'New withdrawal requests are paused. Users see: '.$saved
                : 'Withdrawal message updated. Users see: '.$saved);
        }

        if ($action === 'resume') {
            $availability->resume();

            return $back->with('back_msg', 'Withdrawals are open again. Users can send new requests.');
        }

        if ($action === 'methods') {
            $saved = $availability->saveMethods(
                $request->boolean('withdrawal_upi_enabled'),
                $request->boolean('withdrawal_bank_enabled')
            );
            if (! $saved['ok']) {
                return $back->withInput()->withErrors(['withdrawal_upi_enabled' => $saved['message']]);
            }

            return $back->with('back_msg', 'Withdrawal methods saved: '.$availability->methodsLabel().'.');
        }

        return $back->withErrors(['action' => 'Choose pause or resume.']);
    }

    # Index
    public function index()
    {
        $this->authorize('permissions', [$this->permission_key, 'view']);

        if (request()->ajax()) :
            User::$skipAppends = true;
            $this->capTransactionPageSize();

            $stats = app(AdminDashboardStatsService::class);
            $fees = app(\App\Services\WithdrawalFee::class);
            $data = $this->transactionListQuery()->latest('id');

            #
            switch (request()->filter):
                case 'pending-withdrawals':
                    $data->whereTransferType('withdrawal')->whereStatus(0);
                    if (request()->date) {
                        $data->whereDate('created_at', request()->date);
                    }
                    break;
                    case 'withdrawals':
                        if (request()->date) {
                            $data = $stats->successfulWithdrawalsQuery(request()->date)
                                ->with($this->transactionListRelations())
                                ->latest('id');
                        } else {
                            $data->whereTransferType('withdrawal')->where('status', '!=', 0);
                        }
                        break;
                    case 'deposit-requests':
                        $data->whereTransferType('deposit')->whereStatus(0);
                        if (request()->date) {
                            $data->whereDate('created_at', request()->date);
                        }
                        break;
                    case 'deposits':
                        if (request()->date) {
                            $data = $stats->successfulDepositsQuery(request()->date)
                                ->with($this->transactionListRelations())
                                ->latest('id');
                        } else {
                            $data->whereTransferType('deposit')->where('status', '!=', 0);
                        }
                    break;
                default:
                    if (request()->date) {
                        $data->whereDate('created_at', request()->date);
                    }
                    break;
            endswitch;
            #

            return datatables()->eloquent($data)
                ->filter(function ($query) {
                    $this->applyTransactionSearch($query);
                })
                ->addIndexColumn()
                ->addColumn('user_details', function ($row) {
                    if (! $row->user) {
                        return "<span class='py-1'>User not found</span>";
                    }

                    $uid = e($row->user->uid);
                    $name = e($row->user->name);
                    $edit_route = url('admin/users/'.$row->user->id.'/edit');
                    $user_details = "<span class='py-1'>".$name."</span>";
                    $user_details .= " <small>( UID : <a href='$edit_route' target='_blank'>$uid</a> )</small>";

                    return $user_details;
                })
        
                ->addColumn('payment_info', function ($row) {

                    if(!$row->deposit_screenshot):
                        return $row->payment_info;
                    endif;

                    if(request()->filter == 'deposit-requests' || request()->filter == 'deposits'):
                        return $row->deposit_screenshot ? "<a href='$row->deposit_screenshot_url' target='_blank'>View</a>" : '';
                    endif;

                    return '';

                })

                ->addColumn('amount', function ($row) {
                    if($row->transfer_type == 'withdrawal'):
                        $win_wallet_amount = $row->user->win_wallet_amount ?? 0;
                        $details          =   "<div>₹ $row->amount<div>
                                                <div> <small class='text-success font-italic'>Win Wallet Amount : ₹ $win_wallet_amount </small> </div>";
                    else:
                        $game_wallet_amount = $row->user->game_wallet_amount ?? 0;
                        $details          =   "<div>₹ $row->amount<div>
                                                <div> <small class='text-success font-italic'>Game Wallet Amount : ₹ $game_wallet_amount </small> </div>";
                    endif;
                    return $details;
                })
                ->addColumn('txn_fee_view', function ($row) use ($fees) {
                    if ($row->transfer_type != 'withdrawal') {
                        return '-';
                    }

                    return '₹ '.\App\Services\WithdrawalFee::money($fees->forTransaction($row)['fee']);
                })
                ->addColumn('final_amount_view', function ($row) use ($fees) {
                    if ($row->transfer_type != 'withdrawal') {
                        return '-';
                    }

                    return "<strong class='text-success'>₹ ".\App\Services\WithdrawalFee::money($fees->forTransaction($row)['final']).'</strong>';
                })
                ->addColumn('status_view', function ($row) use ($fees) {
                    $status_action_view         =   '';

                    # Withdrawal
                    if($row->transfer_type == 'withdrawal' && $row->status == 0):
                        $win_wallet_amount = $row->user->win_wallet_amount ?? 0;
                        
                        $disabled                   =   '';
                        if($row->amount > $win_wallet_amount):
                            $disabled               =   '';
                        endif;

                        // $transaction_id             =   $row->wallet->transaction_id;
                        $transaction_id = ($row->wallet) ? $row->wallet->transaction_id : null;
                        
                        $payout                     =   $fees->forTransaction($row);
                        $payout_attrs               =   "data-amount='".\App\Services\WithdrawalFee::money($payout['amount'])."' data-fee='".\App\Services\WithdrawalFee::money($payout['fee'])."' data-final='".\App\Services\WithdrawalFee::money($payout['final'])."'";

                        $status_action_view         =   "<button class='btn btn-success btn-sm transaction-action-btn' data-type='withdrawal' data-action='approve' data-transaction-id='$transaction_id' data-id='$row->id' $payout_attrs $disabled>Approved</button>
                                                        <button class='btn btn-danger btn-sm transaction-action-btn' data-type='withdrawal' data-action='reject' data-transaction-id='$transaction_id' data-id='$row->id'>Rejected</button>";
                    endif;
                    # End Withdrawal
                    
                    # Deposit
                    if($row->transfer_type == 'deposit' && $row->status == 0):
                        $status_action_view         =   "<button class='btn btn-success btn-sm transaction-action-btn' data-type='deposit' data-action='approve' data-id='$row->id'>Approved</button>
                                                        <button class='btn btn-danger btn-sm transaction-action-btn' data-type='deposit' data-action='reject' data-id='$row->id'>Rejected</button>";
                    endif;
                    # End Deposit

                    $remark   = "";
                    if($row->status == 3 && $row->remark):
                        $remark           .= "
                                                <details class='p-3 my-2'>
                                                <summary> Remark </summary>
                                                    <div>$row->remark</div>
                                                </details>
                                                        ";
                    endif;

                    return $status_action_view == '' ? $row->status_view.$remark : $status_action_view;
                })
                ->rawColumns(['user_details', 'payment_info', 'amount', 'final_amount_view', 'status_view', 'action'])
                ->make(true);
        endif;

        return view()->exists($this->index_view) ? view($this->index_view) : abort(404);
    }
    # Index

    /**
     * One page of payments or withdrawals, with the user and wallet already loaded.
     * Admin lists include users whose mobile is not verified, which the app scope hides.
     */
    private function transactionListQuery()
    {
        return $this->eloquentModel()->with($this->transactionListRelations());
    }

    private function transactionListRelations(): array
    {
        return [
            'user' => function ($query) {
                $query->withoutGlobalScopes()->select(
                    'id',
                    'uid',
                    'name',
                    'mobile',
                    'game_wallet_amount',
                    'win_wallet_amount'
                );
            },
            'wallet' => function ($query) {
                $query->select('id', 'transaction_id');
            },
        ];
    }

    private function capTransactionPageSize(): void
    {
        $length = (int) request()->input('length', 10);
        if ($length < 1) {
            request()->merge(['length' => 10]);
        } elseif ($length > 100) {
            request()->merge(['length' => 100]);
        }
    }

    private function applyTransactionSearch($query): void
    {
        $keyword = AdminSearch::keyword();
        if ($keyword === '') {
            return;
        }

        $like = '%'.addcslashes($keyword, '%_\\').'%';
        $userIds = User::query()
            ->withoutGlobalScopes()
            ->where(function ($user) use ($keyword, $like) {
                $user->where('name', 'like', $like)
                    ->orWhere('uid', 'like', $like)
                    ->orWhere('mobile', 'like', $like);
                if (ctype_digit($keyword)) {
                    $user->orWhere('id', (int) $keyword);
                }
            })
            ->limit(200)
            ->pluck('id')
            ->all();

        $query->where(function ($inner) use ($keyword, $like, $userIds) {
            $inner->where('txn_id', 'like', $like)
                ->orWhere('payment_info', 'like', $like);
            if (is_numeric($keyword)) {
                $inner->orWhere('amount', $keyword);
            }
            if ($userIds !== []) {
                $inner->orWhereIn('user_id', $userIds);
            }
        });
    }

    # Create
    public function create()
    {
        $this->authorize('permissions', [$this->permission_key, 'create']);
        return view()->exists($this->create_or_edit_view) ? view($this->create_or_edit_view) : abort(404);
    }
    # End Create

    #################################################################### Store ####################################################################

    # Validation : Step 1
    public function validation()
    {
        request()->validate([
            'name'                      =>  "required|max:225",
            'mobile'                    =>  "required|digits:10|unique:$this->table_name,mobile," . request()->id,
            // 'email'                     =>  "email",
            // 'dob'                       =>  "date",
            'status'                    =>  "required|in:0,1",
        ]);
    }
    # End Validation : Step 1

    # Custom Create Or Update : Step 2
    public function updateOrCreate()
    {
        $uid                     =  request()->uid ? request()->uid : "LF" . random_int(10000000, 99999999);;

        $profile                 =   uploadFile('profile', "profile/$uid/");
        $kyc_document_front      =   uploadFile('kyc_document_front', "kyc_document_front/$uid/");
        $kyc_document_back       =   uploadFile('kyc_document_back', "kyc_document_back/$uid/");

        $record = $this->eloquentModel()->updateOrCreate(
            [
                'id'                    => request()->id
            ],
            [
                'uid'                   => $uid,
                'name'                  => request()->name,
                'mobile'                => request()->mobile,
                'email'                 => request()->email,
                'profile'               => $profile,
                'dob'                   => request()->dob,
                'state_id'              => request()->state_id,
                'document_type_id'      => request()->document_type_id,
                'document_id'           => request()->document_id,
                'kyc_document_front'    => $kyc_document_front,
                'kyc_document_back'     => $kyc_document_back,
                'kyc_status'            => request()->kyc_status,
                'status'                => request()->status,
            ]
        );

        return $record;
    }
    # End Custom Create Or Update : Step 2

    # Store : Step 3
    public function store()
    {
        $this->authorize('permissions', [$this->permission_key, 'create']);

        # Custom method for validation
        $this->validation();
        # Custom method for validation

        # Update Or Create
        $result   =     $this->updateOrCreate();
        # End Update Or Create

        if ($result) :
            $back_msg                            =   $result->wasRecentlyCreated ?
                "<div class='alert alert-success'>Record added successfully </div>"
                :
                "<div class='alert alert-success'>Record udpated successfully </div>";
        else :
            $back_msg                            =   "<div class='alert alert-danger'>Some error occured</div>";
        endif;

        return redirect()->route($this->index_route)->with('back_msg', $back_msg);
    }
    # End Store : Step 3

    #################################################################### !Store ####################################################################

    public function show($id)
    {
        $this->authorize('permissions', [$this->permission_key, 'view']);
    }

    public function edit($id)
    {
        $this->authorize('permissions', [$this->permission_key, 'edit']);

        $record                 =   $this->eloquentModel()->find($id);

        return view()->exists($this->create_or_edit_view) ? view($this->create_or_edit_view, compact('record')) : abort(404);
    }

    public function update(Request $request, $id)
    {
    }

    public function destroy($id)
    {
        $this->authorize('permissions', [$this->permission_key, 'delete']);
        $record     =   $this->eloquentModel()->find($id);
        $record->delete();

        return back()->with('back_msg', "<div class='alert alert-success'>Record deleted successfully</div>");
    }
}
