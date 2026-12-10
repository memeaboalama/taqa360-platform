<table class="table table-bordered align-middle mb-0 datatable">
                    <thead>
                    <tr>
                        <th>{{ __('admin::home.ID') }}</th>
                        <th>{{ __('admin::home.Title') }}</th>
                        <th>{{ __('admin::home.Send Name') }}</th>
                        <th>{{ __('admin::home.Date') }}</th>
                        <th class="text-center">{{ __('admin::home.Action') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $row)
                    <tr wire:key="notification-row-{{ $row->id }}">
                        <td>{{ $row->id }}</td>
                        <td>{{ $row->title }}</td>
                        <td>{{ $row->admin?->name ?? '-' }}</td>
                        <td>{{ \Carbon\Carbon::parse($row->created_at)->format('j F Y') }}</td>
                        <td class="text-center">
                            <div class="hstack gap-2">
                                <a href="javascript:void(0);" class="btn btn-icon btn-sm btn-info-transparent rounded-pill" title="view" wire:click="$emit('showNotification',{{ $row->id }})"><i class="ri-eye-line"></i></a>
                            </div>
                        </td>
                    </tr>
                        @endforeach
                    </tbody>
                    </table>
