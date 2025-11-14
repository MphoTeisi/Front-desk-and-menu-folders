<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Workflow;
use App\Models\WorkflowStep;
use App\Models\WorkflowStepEntity;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class WorkflowController extends Controller

{


    public function index(Request $request)
    {
        if ($request->ajax()) {
            $workflows = Workflow::withCount('steps')->latest();
            
            return DataTables::of($workflows)
                ->addColumn('status', function($workflow) {
                    return $workflow->is_active 
                        ? '<span class="badge bg-success">Active</span>' 
                        : '<span class="badge bg-secondary">Inactive</span>';
                })
                ->addColumn('steps_count', fn($workflow) => $workflow->steps_count)
                ->addColumn('actions', function($workflow) {
                    return '
                        <button class="btn btn-sm btn-info edit-workflow-btn" data-id="'.$workflow->id.'">
                             Edit
                        </button>
                        <button class="btn btn-sm btn-warning view-steps-btn" data-id="'.$workflow->id.'">
                             Steps
                        </button>
                        <button class="btn btn-sm btn-danger delete-workflow-btn" data-id="'.$workflow->id.'">
                             Delete
                        </button>
                    ';
                })
                ->rawColumns(['status', 'actions'])
                ->make(true);
        }


        $entityTypes = $this->getEntityTypes();
        $roles = Role::pluck('name', 'id');
        $users = $this->getAllUsers();

        return view('admin.workflows.index', compact('entityTypes', 'roles', 'users'));
    }

    /**
     * Show the form for creating a new workflow (redirects to index)
     */
    public function create()
    {
        return redirect()->route('admin.workflows.index')->with('openCreateModal', true);
    }

    /**
     * Store a newly created workflow
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'entity_type' => ['required', 'string', Rule::in(array_keys($this->getEntityTypes()))],
            'steps' => 'required|array|min:1',
            'steps.*.name' => 'required|string|max:255',
            'steps.*.entity_ids' => 'required|array|min:1',
            'steps.*.entity_ids.*' => 'required|string',
            'steps.*.is_mandatory' => 'sometimes|boolean',
        ]);

        $workflow = DB::transaction(function () use ($validated) {
          
          
            $workflow = Workflow::create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'entity_type' => $validated['entity_type'],
                'created_by' => auth('admin')->id(),
            ]);

            foreach ($validated['steps'] as $index => $stepData) {
                $step = $workflow->steps()->create([
                    'name' => $stepData['name'],
                    'order' => $index + 1,
                    'is_mandatory' => !empty($stepData['is_mandatory']),
                ]);

                $this->processStepEntities($step, $stepData['entity_ids']);
            }

            return $workflow;
        });

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Workflow created successfully.',
                'workflow' => $workflow->load('steps')
            ], 201);
        }

        return redirect()->route('admin.workflows.index')
            ->with('success', 'Workflow created successfully.');
    }

    /**
     * Display the specified workflow
     */
    public function show(Workflow $workflow)
    {
        $workflow->load(['steps.entities', 'steps.roles', 'steps.users']);
        
        if (request()->ajax() || request()->wantsJson()) {
            return response()->json($workflow);
        }

        return view('admin.workflows.show', compact('workflow'));
    }

    /**
     * Show the form for editing the specified workflow
     */
    public function edit(Request $request, Workflow $workflow)
{
    // Eager load all necessary relationships
    $workflow->load([
        'steps' => function($query) {
            $query->orderBy('order');
        },
        'steps.roles',
        'steps.users'
    ]);

    // Get the entity types and roles
    $entityTypes = $this->getEntityTypes();
    $roles = Role::pluck('name', 'id');
    $users = $this->getAllUsers();

    // Transform the workflow data to include step entities in the format expected by the frontend
    $workflowData = [
        'id' => $workflow->id,
        'name' => $workflow->name,
        'description' => $workflow->description,
        'entity_type' => $workflow->entity_type,
        'is_active' => $workflow->is_active,
        'steps' => $workflow->steps->map(function($step) {
            return [
                'id' => $step->id,
                'name' => $step->name,
                'is_mandatory' => $step->is_mandatory,
                'entity_ids' => $step->entities->map(function($entity) {
                    return $entity->entity_type === Role::class 
                        ? 'role_' . $entity->entity_id 
                        : 'user_' . $entity->entity_id;
                })->toArray(),
                'roles' => $step->roles->map(function($role) {
                    return [
                        'id' => $role->id,
                        'name' => $role->name
                    ];
                }),
                'users' => $step->users->map(function($user) {
                    return [
                        'id' => $user->id,
                        'name' => $user->name
                    ];
                })
            ];
        })
    ];

    if ($request->ajax()) {
        return response()->json([
            'workflow' => $workflowData,
            'entityTypes' => $entityTypes,
            'roles' => $roles,
            'users' => $users
        ]);
    }

    // For non-AJAX, redirect back to index and open edit modal for this workflow
    return redirect()->route('admin.workflows.index')
        ->with('openEditModalId', $workflow->id);
}

    /**
     * Show the steps for a workflow
     */
    public function steps(Request $request, Workflow $workflow)
    {
        $workflow->load(['steps.entities', 'steps.roles', 'steps.users']);
        
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json($workflow);
        }

        return view('admin.workflows.steps', compact('workflow'));
    }

    /**
     * Update the specified workflow
     */
    public function update(Request $request, Workflow $workflow)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'entity_type' => ['required', 'string', Rule::in(array_keys($this->getEntityTypes()))],
            'is_active' => 'sometimes|boolean',
            'steps' => 'required|array|min:1',
            'steps.*.id' => 'nullable|exists:workflow_steps,id',
            'steps.*.name' => 'required|string|max:255',
            'steps.*.entity_ids' => 'required|array|min:1',
            'steps.*.entity_ids.*' => 'required|string',
            'steps.*.is_mandatory' => 'sometimes|boolean',
        ]);

        $isActive = $request->boolean('is_active');

        DB::transaction(function () use ($workflow, $validated, $isActive) {
            $workflow->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'entity_type' => $validated['entity_type'],
                'is_active' => $isActive,
            ]);

            $existingStepIds = [];

            foreach ($validated['steps'] as $index => $stepData) {
                $step = $workflow->steps()->updateOrCreate(
                    ['id' => $stepData['id'] ?? null],
                    [
                        'name' => $stepData['name'],
                        'order' => $index + 1,
                        'is_mandatory' => !empty($stepData['is_mandatory']),
                    ]
                );

                $this->processStepEntities($step, $stepData['entity_ids']);
                $existingStepIds[] = $step->id;
            }

            // Delete steps that were removed
            $workflow->steps()->whereNotIn('id', $existingStepIds)->delete();
        });

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Workflow updated successfully.'
            ]);
        }

        return redirect()->route('admin.workflows.index')
            ->with('success', 'Workflow updated successfully.');
    }

    /**
     * Remove the specified workflow
     */
    public function destroy(Workflow $workflow)
    {
        $workflow->delete();

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Workflow deleted successfully.'
            ]);
        }

        return redirect()->route('admin.workflows.index')
            ->with('success', 'Workflow deleted successfully.');
    }

    /**
     * Store a new step for a workflow
     */
    public function storeStep(Request $request, Workflow $workflow)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'order' => 'sometimes|integer',
            'is_mandatory' => 'sometimes|boolean',
            'entity_ids' => 'required|array|min:1',
            'entity_ids.*' => 'required|string',
        ]);

        $step = DB::transaction(function () use ($workflow, $validated) {
            $step = $workflow->steps()->create([
                'name' => $validated['name'],
                'order' => $validated['order'] ?? ($workflow->steps()->max('order') + 1),
                'is_mandatory' => $validated['is_mandatory'] ?? false,
            ]);

            $this->processStepEntities($step, $validated['entity_ids']);

            return $step->load(['entities', 'roles', 'users']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Step created successfully.',
            'step' => $step
        ], 201);
    }

    /**
     * Update a workflow step
     */
    public function updateStep(Request $request, WorkflowStep $step)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'order' => 'sometimes|integer',
            'is_mandatory' => 'sometimes|boolean',
            'entity_ids' => 'required|array|min:1',
            'entity_ids.*' => 'required|string',
        ]);

        DB::transaction(function () use ($step, $validated) {
            $step->update([
                'name' => $validated['name'],
                'order' => $validated['order'] ?? $step->order,
                'is_mandatory' => $validated['is_mandatory'] ?? $step->is_mandatory,
            ]);

            $this->processStepEntities($step, $validated['entity_ids']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Step updated successfully.',
            'step' => $step->fresh(['entities', 'roles', 'users'])
        ]);
    }

    /**
     * Delete a workflow step
     */
    public function deleteStep(WorkflowStep $step)
    {
        $step->delete();

        return response()->json([
            'success' => true,
            'message' => 'Step deleted successfully.'
        ]);
    }

    /**
     * Get form data for creating/editing workflows
     */
    public function getFormData()
    {
        $entityTypes = $this->getEntityTypes();
        $roles = Role::pluck('name', 'id');
        $allUsers = $this->getAllUsers();

        return response()->json([
            'entityTypes' => $entityTypes,
            'roles' => $roles,
            'users' => $allUsers
        ]);
    }

    /**
     * Process step entities and create/update assignments
     */
    protected function processStepEntities($step, array $entityIds)
    {
        // Delete existing entities for this step
        $step->entities()->delete();

        foreach ($entityIds as $entityId) {
            [$type, $id] = explode('_', $entityId, 2);
            $entityType = $type === 'role' ? Role::class : User::class;

            $step->entities()->create([
                'entity_id' => $id,
                'entity_type' => $entityType,
            ]);
        }
    }

    /**
     * Get all users from all authentication guards
     */
    protected function getAllUsers()
    {
        $allUsers = collect();
        
        foreach (Config::get('auth.guards') as $guard => $settings) {
            $provider = Config::get("auth.guards.$guard.provider");
            $model = Config::get("auth.providers.$provider.model");
            
            if (class_exists($model)) {
                $users = $model::select('id', 'username as name')->get()->map(function ($user) use ($guard) {
                    $user->guard = $guard;
                    return $user;
                });
                
                $allUsers = $allUsers->concat($users);
            }
        }
        
        return $allUsers;
    }

    /**
     * Get available entity types for workflows
     */
    protected function getEntityTypes()
    {
        return [
            'App\Models\Invitation' => 'Invitation',
            // Add more entity types as needed
        ];
    }
}