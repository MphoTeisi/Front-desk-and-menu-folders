@extends('layouts.admin')

@section('content')
    <div class="main">
        <!-- MAIN CONTENT -->
        <div class="main-content">
            <div class="container-fluid">
                <h3 class="page-title">Workflow Management</h3>
                <div class="row">
                    <div class="col-md-12">
                        <!-- PANEL NO CONTROLS -->
                        <div class="panel">
                            <div class="panel-heading">
                                <h3 class="panel-title">Workflows<b></b></h3>
                            </div>
                            <div class="panel-body">
                                <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#createWorkflowModal">
                                    Create Workflow
                                </button>
                                <table class="table table-striped" id="workflows-data-table">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Entity Type</th>
                                            <th>Steps</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <!-- DataTables will populate this via AJAX -->
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <!-- END PANEL NO CONTROLS -->
                    </div>
                </div>
            </div>
        </div>
        <!-- END MAIN CONTENT -->
    </div>

    <!-- Create Workflow Modal -->
    <div class="modal fade" id="createWorkflowModal" tabindex="-1" role="dialog" aria-labelledby="createWorkflowModalLabel">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close resetform" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                    <h4 class="modal-title" id="createWorkflowModalLabel">Create Workflow</h4>
                </div>
                <div class="modal-body">
                    <form id="workflow-create-form" method="POST" action="{{ route('admin.workflows.store') }}">
                        @include('admin.workflows._form', [
                            'workflow' => new \App\Models\Workflow(),
                            'entityTypes' => $entityTypes ?? [],
                            'roles' => $roles ?? [],
                        ])
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" id="save-workflow">Save Workflow</button>
                    <button type="button" class="btn btn-danger resetform" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Workflow Modal -->
    <div class="modal fade" id="editWorkflowModal" tabindex="-1" role="dialog" aria-labelledby="editWorkflowModalLabel">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close resetform" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                    <h4 class="modal-title" id="editWorkflowModalLabel">Edit Workflow</h4>
                </div>
                <div class="modal-body" id="edit-workflow-modal-body">
                    <div class="text-center" id="edit-modal-loader" style="display:none;">
                        <span class="label label-default">Loading...</span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" id="update-workflow">Update Workflow</button>
                    <button type="button" class="btn btn-danger resetform" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            $(document).ready(function() {
                $.ajaxSetup({
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    }
                });

                // Initialize DataTable with server-side processing
                var workflowsTable = $('#workflows-data-table').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: "{{ route('admin.workflows.index') }}",
                        type: 'GET'
                    },
                    columns: [
                        { data: 'name', name: 'name' },
                        { 
                            data: 'entity_type', 
                            name: 'entity_type',
                            render: function(data) {
                                return data.split('\\').pop();
                            }
                        },
                        { data: 'steps_count', name: 'steps_count', searchable: false },
                        { data: 'status', name: 'status', orderable: false, searchable: false },
                        { data: 'actions', name: 'actions', orderable: false, searchable: false }
                    ],
                    order: [[0, 'asc']]
                });

                $("#workflows-data-table").css("width", "98.5%");

                // Delete Workflow
                $(document).on('click', '.delete-workflow-btn', function(ev) {
                    ev.preventDefault();
                    var workflowId = $(this).data('id');
                    var url = "{{ route('admin.workflows.destroy', ':id') }}".replace(':id', workflowId);

                    if (!confirm("Are you sure you want to delete this workflow?")) {
                        return;
                    }

                    $.ajax({
                        type: "DELETE",
                        url: url,
                        dataType: 'json',
                        success: function(data) {
                            toastr.success(data.message || 'Workflow deleted successfully');
                            workflowsTable.ajax.reload();
                        },
                        error: function(xhr) {
                            var msg = 'Error deleting workflow';
                            try {
                                var res = xhr && xhr.responseJSON;
                                if (res && res.message) msg = res.message;
                            } catch (e) {}
                            toastr.error(msg);
                            console.log('Error:', xhr);
                        }
                    });
                });

                // Auto-open modal if redirected from create route or if there are validation errors
                @if(session('openCreateModal') || $errors->any())
                    $('#createWorkflowModal').modal('show');
                @endif

                // Handle Edit button click: load form via AJAX into modal
                $(document).on('click', '.edit-workflow-btn', function(ev) {
                    ev.preventDefault();
                    var workflowId = $(this).data('id');
                    var url = "{{ route('admin.workflows.edit', ':id') }}".replace(':id', workflowId);
                    
                    $('#edit-workflow-modal-body').empty();
                    $('#edit-modal-loader').show();
                    $('#editWorkflowModal').modal('show');
                    
                    $.ajax({
                        url: url,
                        method: 'GET',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        dataType: 'json'
                    }).done(function(response) {
                        $('#edit-modal-loader').hide();
                        
                        // Build the edit form with the response data
                        var formHtml = buildEditForm(response);
                        $('#edit-workflow-modal-body').html(formHtml);
                        
                        if (window.initWorkflowForm) {
                            try { window.initWorkflowForm(); } catch (e) { console.error(e); }
                        }
                    }).fail(function() {
                        $('#edit-modal-loader').hide();
                        $('#editWorkflowModal').modal('hide');
                        toastr.error('Failed to load edit form');
                    });
                });

                // Handle View Steps button click
                $(document).on('click', '.view-steps-btn', function(ev) {
                    ev.preventDefault();
                    var workflowId = $(this).data('id');
                    var url = "{{ route('admin.workflows.steps', ':id') }}".replace(':id', workflowId);
                    window.location.href = url;
                });

                       function buildEditForm(data) {
                    var workflow = data.workflow;
                    var entityTypes = data.entityTypes || [];
                    var roles = data.roles || [];
                    var users = data.users || [];
                    
                    // Create form element
                    var $form = $('<form>', {
                        id: 'workflow-edit-form',
                        method: 'POST',
                        action: "{{ route('admin.workflows.update', ':id') }}".replace(':id', workflow.id)
                    });
                    
                    // Add CSRF token and method spoofing
                    $form.append(
                        $('<input>', { type: 'hidden', name: '_token', value: $('meta[name="csrf-token"]').attr('content') }),
                        $('<input>', { type: 'hidden', name: '_method', value: 'PUT' })
                    );
                    
                    // Create form groups for basic fields
                    var $formGroup1 = $('<div>', { class: 'row mb-3' });
                    
                    // Name field
                    var $nameCol = $('<div>', { class: 'col-md-6' });
                    $nameCol.append(
                        $('<label>', { 
                            'for': 'name', 
                            class: 'form-label',
                            text: 'Workflow Name '
                        }).append($('<span>', { class: 'text-danger', text: '*' }))
                    );
                    $nameCol.append(
                        $('<input>', {
                            type: 'text',
                            class: 'form-control',
                            id: 'name',
                            name: 'name',
                            value: workflow.name || '',
                            required: true
                        })
                    );
                    
                    // Entity Type field
                    var $entityTypeCol = $('<div>', { class: 'col-md-6' });
                    $entityTypeCol.append(
                        $('<label>', { 
                            'for': 'entity_type', 
                            class: 'form-label',
                            text: 'Entity Type '
                        }).append($('<span>', { class: 'text-danger', text: '*' }))
                    );
                    
                    var $entityTypeSelect = $('<select>', {
                        class: 'form-control select2-entities',
                        id: 'entity_type',
                        name: 'entity_type',
                        required: true,
                        'data-placeholder': 'Select entity type'
                    });
                    
                    $entityTypeSelect.append($('<option>', { value: '', text: 'Select Entity Type' }));
                    
                    // Add entity type options
                    $.each(entityTypes, function(key, value) {
                        $entityTypeSelect.append(
                            $('<option>', {
                                value: key,
                                text: value,
                                selected: (workflow.entity_type === key)
                            })
                        );
                    });
                    
                    $entityTypeCol.append($entityTypeSelect);
                    
                    // Add columns to first row
                    $formGroup1.append($nameCol).append($entityTypeCol);
                    
                    // Description field
                    var $descriptionGroup = $('<div>', { class: 'mb-3' });
                    $descriptionGroup.append(
                        $('<label>', { 
                            'for': 'description', 
                            class: 'form-label',
                            text: 'Description'
                        })
                    );
                    $descriptionGroup.append(
                        $('<textarea>', {
                            class: 'form-control',
                            id: 'description',
                            name: 'description',
                            rows: 2,
                            text: workflow.description || ''
                        })
                    );
                    
                    // Active checkbox
                    var $activeGroup = $('<div>', { class: 'mb-3 form-check' });
                    $activeGroup.append(
                        $('<input>', {
                            type: 'checkbox',
                            class: 'form-check-input',
                            id: 'is_active',
                            name: 'is_active',
                            value: '1',
                            checked: workflow.is_active
                        })
                    );
                    $activeGroup.append(
                        $('<label>', {
                            class: 'form-check-label',
                            'for': 'is_active',
                            text: 'Active'
                        })
                    );
                    
                    // Horizontal rule and steps heading
                    var $hr = $('<hr>', { class: 'my-4' });
                    var $stepsHeading = $('<h5>', { text: 'Workflow Steps' });
                    
                    // Steps container
                    var $stepsContainer = $('<div>', { id: 'steps-container' });
                    
                    // Add existing steps or create a default step
                    if (workflow.steps && workflow.steps.length > 0) {
                        $.each(workflow.steps, function(index, step) {
                            var $stepItem = createStepItem(index, step, roles, users);
                            $stepsContainer.append($stepItem);
                        });
                    } else {
                        var $stepItem = createStepItem(0, null, roles, users);
                        $stepsContainer.append($stepItem);
                    }
                    
                    // Add step button
                    var $addStepBtn = $('<div>', { class: 'mb-4' });
                    var $addBtn = $('<button>', {
                        type: 'button',
                        class: 'btn btn-outline-primary',
                        id: 'add-step'
                    });
                    $addBtn.append($('<i>', { class: 'fas fa-plus me-1' }));
                    $addBtn.append(' Add Step');
                    $addStepBtn.append($addBtn);
                    
                    // Create step template
                    var $stepTemplate = createStepTemplate(roles, users);
                    
                    // Append all elements to form
                    $form.append($formGroup1);
                    $form.append($descriptionGroup);
                    $form.append($activeGroup);
                    $form.append($hr);
                    $form.append($stepsHeading);
                    $form.append($stepsContainer);
                    $form.append($addStepBtn);
                    $form.append($stepTemplate);
                    
                    // Initialize select2 after form is added to DOM
                    setTimeout(function() {
                        if ($.fn.select2) {
                            $('.select2-entities').select2({
                                width: '100%',
                                dropdownParent: $('#editWorkflowModal')
                            });
                        }
                        
                        // Initialize workflow form functionality
                        if (window.initWorkflowForm) {
                            try { 
                                window.initWorkflowForm(); 
                            } catch (e) { 
                                console.error(e); 
                            }
                        }
                    }, 100);
                    
                    return $form;
                }

// Helper function to create a step item
function createStepItem(index, step, roles, users) {
    var $stepItem = $('<div>', {
        class: 'step-item card mb-3'
    });
    $stepItem.attr('data-index', index);
    
    var $cardBody = $('<div>', { class: 'card-body' });
    var $row = $('<div>', { class: 'row' });
    
    // Step Name column
    var $nameCol = $('<div>', { class: 'col-md-4' });
    $nameCol.append($('<label>', { class: 'form-label', text: 'Step Name *' }));
    $nameCol.append(
        $('<input>', {
            type: 'text',
            class: 'form-control',
            name: 'steps[' + index + '][name]',
            value: step ? step.name : '',
            required: true
        })
    );
    
    // Add hidden ID field if editing existing step
    if (step && step.id) {
        $nameCol.append(
            $('<input>', {
                type: 'hidden',
                name: 'steps[' + index + '][id]',
                value: step.id
            })
        );
    }
    
    // Assign Entities column
    var $entitiesCol = $('<div>', { class: 'col-md-4' });
    $entitiesCol.append($('<label>', { class: 'form-label', text: 'Assign Entities *' }));
    
    var $entitiesSelect = $('<select>', {
        class: 'form-select select2-entities',
        name: 'steps[' + index + '][entity_ids][]',
        multiple: 'multiple',
        required: true
    });
    
    // Add role options
    $.each(roles, function(id, name) {
        var isSelected = false;
        if (step && step.roles) {
            $.each(step.roles, function(idx, role) {
                if (role.id == id) {
                    isSelected = true;
                    return false;
                }
            });
        }
        $entitiesSelect.append(
            $('<option>', {
                value: 'role_' + id,
                text: 'Role: ' + name,
                selected: isSelected
            })
        );
    });
    
    // Add user options
    $.each(users, function(idx, user) {
        var isSelected = false;
        if (step && step.users) {
            $.each(step.users, function(i, u) {
                if (u.id == user.id) {
                    isSelected = true;
                    return false;
                }
            });
        }
        $entitiesSelect.append(
            $('<option>', {
                value: 'user_' + user.id,
                text: 'User: ' + user.name,
                selected: isSelected
            })
        );
    });
    
    $entitiesCol.append($entitiesSelect);
    
    // Mandatory column
    var isMandatory = step ? step.is_mandatory : true;
    var $mandatoryCol = $('<div>', { class: 'col-md-3' });
    $mandatoryCol.append($('<div>', { class: 'mb-1' }).append($('<strong>', { text: 'Mandatory' })));
    
    var $mandatoryWrapper = $('<div>', { class: 'mb-3 mt-3' });
    var $mandatoryBtn = $('<span>', {
        class: 'btn btn-outline-primary btn-sm px-0 py-1 d-inline-flex align-items-center justify-content-center'
    });
    $mandatoryBtn.css('min-width', '28px');
    
    $mandatoryBtn.append(
        $('<input>', {
            class: 'form-check-input me-0',
            type: 'checkbox',
            name: 'steps[' + index + '][is_mandatory]',
            value: '1',
            id: 'mandatory-' + index,
            checked: isMandatory
        })
    );
    
    $mandatoryWrapper.append($mandatoryBtn);
    $mandatoryCol.append($mandatoryWrapper);
    
    // Remove button column
    var $removeCol = $('<div>', { class: 'col-md-1 d-flex align-items-end' });
    var $removeBtn = $('<button>', {
        type: 'button',
        class: 'btn btn-danger btn-sm px-2 py-1 shadow-sm remove-step',
        title: 'Remove step'
    });
    $removeBtn.attr('aria-label', 'Remove step');
    $removeBtn.css('min-width', '40px');
    $removeBtn.append($('<i>', { class: 'fas fa-trash' }));
    
    $removeCol.append($removeBtn);
    
    // Assemble the row
    $row.append($nameCol);
    $row.append($entitiesCol);
    $row.append($mandatoryCol);
    $row.append($removeCol);
    
    $cardBody.append($row);
    $stepItem.append($cardBody);
    
    return $stepItem;
}

// Helper function to create step template
function createStepTemplate(roles, users) {
    var $template = $('<template>', { id: 'step-template' });
    
    var $stepItem = $('<div>', { class: 'step-item card mb-3' });
    $stepItem.attr('data-index', '__INDEX__');
    
    var $cardBody = $('<div>', { class: 'card-body' });
    var $row = $('<div>', { class: 'row' });
    
    // Step Name column
    var $nameCol = $('<div>', { class: 'col-md-4' });
    $nameCol.append($('<label>', { class: 'form-label', text: 'Step Name *' }));
    $nameCol.append(
        $('<input>', {
            type: 'text',
            class: 'form-control',
            name: 'steps[__INDEX__][name]',
            required: true
        })
    );
    
    // Assign Entities column
    var $entitiesCol = $('<div>', { class: 'col-md-4' });
    $entitiesCol.append($('<label>', { class: 'form-label', text: 'Assign Entities *' }));
    
    var $entitiesSelect = $('<select>', {
        class: 'form-select select2-entities',
        name: 'steps[__INDEX__][entity_ids][]',
        multiple: 'multiple',
        required: true
    });
    
    // Add roles to template
    $.each(roles, function(id, name) {
        $entitiesSelect.append(
            $('<option>', {
                value: 'role_' + id,
                text: 'Role: ' + name
            })
        );
    });
    
    // Add users to template
    $.each(users, function(idx, user) {
        $entitiesSelect.append(
            $('<option>', {
                value: 'user_' + user.id,
                text: 'User: ' + user.name
            })
        );
    });
    
    $entitiesCol.append($entitiesSelect);
    
    // Mandatory column
    var $mandatoryCol = $('<div>', { class: 'col-md-3' });
    $mandatoryCol.append($('<div>', { class: 'mb-1' }).append($('<strong>', { text: 'Mandatory' })));
    
    var $mandatoryWrapper = $('<div>', { class: 'mb-3 mt-3' });
    var $mandatoryBtn = $('<span>', {
        class: 'btn btn-outline-primary btn-sm px-0 py-1 d-inline-flex align-items-center justify-content-center'
    });
    $mandatoryBtn.css('min-width', '28px');
    
    $mandatoryBtn.append(
        $('<input>', {
            class: 'form-check-input me-0',
            type: 'checkbox',
            name: 'steps[__INDEX__][is_mandatory]',
            value: '1',
            id: 'mandatory-__INDEX__',
            checked: true
        })
    );
    
    $mandatoryWrapper.append($mandatoryBtn);
    $mandatoryCol.append($mandatoryWrapper);
    
    // Remove button column
    var $removeCol = $('<div>', { class: 'col-md-1 d-flex align-items-end' });
    var $removeBtn = $('<button>', {
        type: 'button',
        class: 'btn btn-danger btn-sm px-2 py-1 shadow-sm remove-step',
        title: 'Remove step'
    });
    $removeBtn.attr('aria-label', 'Remove step');
    $removeBtn.css('min-width', '40px');
    $removeBtn.append($('<i>', { class: 'fas fa-trash' }));
    
    $removeCol.append($removeBtn);
    
    // Assemble the template
    $row.append($nameCol);
    $row.append($entitiesCol);
    $row.append($mandatoryCol);
    $row.append($removeCol);
    
    $cardBody.append($row);
    $stepItem.append($cardBody);
    
    $template.html($stepItem.prop('outerHTML'));
    
    return $template;
}

                // AJAX submit for create and edit forms
                function clearFormErrors(form){
                    form.find('.is-invalid').removeClass('is-invalid');
                    form.find('.invalid-feedback.ajax-error').remove();
                    form.find('.has-error').removeClass('has-error');
                    form.find('.help-block').remove();
                }

                function clearLoadingState(btn){
                    try{
                        btn.prop('disabled', false);
                        btn.find('.spinner-border, i.glyphicon-refresh').remove();
                    }catch(e){ console.error('clearLoadingState error', e); }
                }

                function showValidationErrors(form, errors){
                    Object.keys(errors).forEach(function(field){
                        var selector = '[name="'+field+'"]';
                        if (field.indexOf('.') !== -1){
                            var alt = field.replace(/\.(\d+)\.(\w+)/g, '[$1][$2]').replace(/\./g, '][');
                            selector = '[name="'+field+'"],' + '[name="'+alt+'"]';
                        }
                        var input = form.find(selector).first();
                        if (!input || input.length === 0){
                            input = form.find('[name^="'+field.split('.')[0]+'["]');
                        }
                        if (input && input.length){
                            input.addClass('is-invalid');
                            var $formGroup = input.closest('.form-group');
                            $formGroup.addClass('has-error');
                            var msg = errors[field].join('<br>');
                            input.first().after('<span class="help-block ajax-error">'+msg+'</span>');
                        }
                    });
                }

                function submitWorkflowForm(form, submitBtn) {
                    var url = form.attr('action');
                    var method = (form.find('input[name=_method]').val() || form.attr('method') || 'POST').toUpperCase();

                    clearFormErrors(form);
                    submitBtn.prop('disabled', true).append(' <i class="glyphicon glyphicon-refresh glyphicon-spin"></i>');

                    $.ajax({
                        url: url,
                        method: method,
                        data: form.serialize(),
                        dataType: 'json'
                    }).done(function(resp){
                        clearLoadingState(submitBtn);
                        var message = (resp && resp.message) ? resp.message : 'Workflow saved successfully';
                        toastr.success(message);
                        form.closest('.modal').modal('hide');

                        // Reset form after successful submission
                        form[0].reset();
                        
                        // Reload DataTable
                        workflowsTable.ajax.reload();

                    }).fail(function(xhr){
                        clearLoadingState(submitBtn);
                        if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors){
                            showValidationErrors(form, xhr.responseJSON.errors);
                            toastr.error('Please fix the highlighted errors.');
                        } else {
                            var msg = 'An error occurred while saving the workflow.';
                            try { if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message; } catch(e){}
                            toastr.error(msg);
                            console.error(xhr);
                        }
                    });
                }

                // Save workflow button click handler (Create)
                $(document).on('click', '#save-workflow', function(ev){
                    ev.preventDefault();
                    var btn = $(this);
                    var form = $('#workflow-create-form');
                    if (form && form.length) {
                        submitWorkflowForm(form, btn);
                    }
                });

                // Update workflow button click handler (Edit)
                $(document).on('click', '#update-workflow', function(ev){
                    ev.preventDefault();
                    var btn = $(this);
                    var form = $('#workflow-edit-form');
                    if (form && form.length) {
                        submitWorkflowForm(form, btn);
                    }
                });

                // Remove any old submit handlers and prevent form submission
                $(document).on('submit', '#workflow-create-form, #workflow-edit-form', function(ev){
                    ev.preventDefault();
                    return false;
                });

                // Auto-open edit modal for a specific workflow if flagged in session
                @if(session('openEditModalId'))
                    (function(){
                        var id = {{ (int) session('openEditModalId') }};
                        setTimeout(function() {
                            $('.edit-workflow-btn[data-id="'+id+'"]').trigger('click');
                        }, 500);
                    })();
                @endif
            });
        </script>
    @endpush
@endsection