<?php

return [
    // Auth
    'auth' => [
        'invalid_credentials' => 'Invalid credentials.',
        'email_taken' => 'This email is already registered.',
        'unauthorized' => 'Unauthorized.',
        'forbidden' => 'You do not have permission to perform this action.',
    ],
    // Validation
    'validation' => [
        'required' => 'The :attribute field is required.',
        'email' => 'The :attribute must be a valid email address.',
        'min' => 'The :attribute must be at least :min characters.',
        'unique' => 'The :attribute has already been taken.',
        'confirmed' => 'The :attribute confirmation does not match.',
    ],
    // Entities
    'entity' => [
        'not_found' => 'Entity not found.',
        'created' => 'Entity created successfully.',
        'updated' => 'Entity updated successfully.',
        'deleted' => 'Entity deleted successfully.',
        'slug_taken' => 'This slug is already in use.',
    ],
    // Records
    'record' => [
        'not_found' => 'Record not found.',
        'created' => 'Record created successfully.',
        'updated' => 'Record updated successfully.',
        'deleted' => 'Record deleted successfully.',
    ],
    // Workspace
    'workspace' => [
        'not_found' => 'Workspace not found.',
        'inactive' => 'This workspace is inactive.',
        'disabled' => 'Workspace disabled.',
        'enabled' => 'Workspace enabled.',
    ],
    // AI
    'ai' => [
        'rate_limited' => 'Too many AI requests. Please wait a moment.',
        'inference_failed' => 'AI inference failed. Please try again.',
    ],
    // General
    'general' => [
        'server_error' => 'An unexpected error occurred.',
        'not_found' => 'Resource not found.',
    ],
];
