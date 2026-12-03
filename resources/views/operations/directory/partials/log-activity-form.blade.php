{{--
    Log an activity with this directory contact against a repair order. Records what happened; nothing is sent.
    Expects: $loggableRepairOrders, and exactly one of $logOrganizationId / $logPersonId.
--}}
@if ($loggableRepairOrders->isNotEmpty())
    <div class="card mb-3" data-directory-log-activity>
        <div class="card-header"><h3 class="card-title">Log activity</h3></div>
        <form method="POST" action="{{ route('operations.directory.log-activity') }}" class="card-body">
            @csrf
            @isset($logOrganizationId)<input type="hidden" name="organization_id" value="{{ $logOrganizationId }}">@endisset
            @isset($logPersonId)<input type="hidden" name="person_id" value="{{ $logPersonId }}">@endisset
            <div class="row g-2 mb-2">
                <div class="col-md-4">
                    <label class="form-label" for="log-activity-ro">Repair order</label>
                    <select class="form-select" id="log-activity-ro" name="repair_order_id" required>
                        @foreach ($loggableRepairOrders as $loggableRo)
                            <option value="{{ $loggableRo->id }}">RO {{ $loggableRo->repair_order_id }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="log-activity-channel">How</label>
                    <select class="form-select" id="log-activity-channel" name="channel" required>
                        <option value="phone">Phone call</option>
                        <option value="email">Email</option>
                        <option value="in_person">In person</option>
                        <option value="internal">Other</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="log-activity-direction">Direction</label>
                    <select class="form-select" id="log-activity-direction" name="direction" required>
                        <option value="outbound">We contacted them</option>
                        <option value="inbound">They contacted us</option>
                    </select>
                </div>
            </div>
            <label class="form-label" for="log-activity-summary">What happened</label>
            <textarea class="form-control mb-2" id="log-activity-summary" name="summary" rows="2" maxlength="1000" required></textarea>
            <button type="submit" class="btn btn-primary btn-sm">Log activity</button>
        </form>
    </div>
@endif
