@extends('layouts.app')

@section('content')
<div class="g">
    <x-kpi label="Open tickets" :value="$tickets->where('status', 'open')->count()" :highlight="true" />
    <x-kpi label="In progress" :value="$tickets->whereIn('status', ['in_progress', 'escalated'])->count()" />
    <x-kpi label="Resolved" :value="$tickets->where('status', 'resolved')->count()" />
    <x-kpi label="Total" :value="$tickets->count()" />
</div>

<div class="g" style="margin-top:14px">
    <div class="c s5">
        <div class="chead"><h3>Raise a ticket</h3></div>
        <form method="POST" action="{{ route('member.tickets.store') }}" data-guard>
            @csrf
            <div class="grid2">
                <div class="field">
                    <label for="t-category">Category <span class="req">*</span></label>
                    <select class="inp" id="t-category" name="category" required>
                        @foreach ($categories as $value => $label)
                            <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="t-priority">Priority</label>
                    <select class="inp" id="t-priority" name="priority">
                        @foreach (['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('priority', 'normal') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field" style="grid-column:1/-1">
                    <label for="t-subject">Subject <span class="req">*</span></label>
                    <input class="inp" id="t-subject" name="subject" value="{{ old('subject') }}" required maxlength="160">
                    @error('subject')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field" style="grid-column:1/-1">
                    <label for="t-description">Description</label>
                    <textarea class="inp" id="t-description" name="description" rows="4" maxlength="2000">{{ old('description') }}</textarea>
                    @error('description')<div class="err">{{ $message }}</div>@enderror
                </div>
            </div>
            <button class="bt" type="submit" style="margin-top:10px">Submit ticket</button>
        </form>
    </div>

    <div class="c s7">
        <div class="chead"><h3>Your tickets</h3></div>
        <div class="tw">
            <table>
                <thead><tr><th>Ticket</th><th>Subject</th><th>Category</th><th>Priority</th><th>Status</th><th>Opened</th></tr></thead>
                <tbody>
                    @forelse ($tickets as $ticket)
                        <tr>
                            <td><b>{{ $ticket->ticket_no }}</b></td>
                            <td>{{ $ticket->subject }}</td>
                            <td>{{ \Illuminate\Support\Str::headline($ticket->category) }}</td>
                            <td><x-pill :status="$ticket->priority" /></td>
                            <td><x-pill :status="$ticket->status" /></td>
                            <td>{{ $ticket->created_at?->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty"><p>No support tickets yet.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
