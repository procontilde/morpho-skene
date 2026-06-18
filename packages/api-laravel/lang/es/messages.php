<?php

return [
    'auth' => [
        'invalid_credentials' => 'Credenciales inválidas.',
        'email_taken' => 'Este correo electrónico ya está registrado.',
        'unauthorized' => 'No autorizado.',
        'forbidden' => 'No tienes permiso para realizar esta acción.',
    ],
    'validation' => [
        'required' => 'El campo :attribute es obligatorio.',
        'email' => 'El campo :attribute debe ser un correo electrónico válido.',
        'min' => 'El campo :attribute debe tener al menos :min caracteres.',
        'unique' => 'El campo :attribute ya ha sido usado.',
        'confirmed' => 'La confirmación del campo :attribute no coincide.',
    ],
    'entity' => [
        'not_found' => 'Entidad no encontrada.',
        'created' => 'Entidad creada correctamente.',
        'updated' => 'Entidad actualizada correctamente.',
        'deleted' => 'Entidad eliminada correctamente.',
        'slug_taken' => 'Este slug ya está en uso.',
    ],
    'record' => [
        'not_found' => 'Registro no encontrado.',
        'created' => 'Registro creado correctamente.',
        'updated' => 'Registro actualizado correctamente.',
        'deleted' => 'Registro eliminado correctamente.',
    ],
    'workspace' => [
        'not_found' => 'Espacio de trabajo no encontrado.',
        'inactive' => 'Este espacio de trabajo está inactivo.',
        'disabled' => 'Espacio de trabajo desactivado.',
        'enabled' => 'Espacio de trabajo activado.',
    ],
    'ai' => [
        'rate_limited' => 'Demasiadas peticiones a la IA. Por favor, espera un momento.',
        'inference_failed' => 'La inferencia con IA ha fallado. Por favor, inténtalo de nuevo.',
    ],
    'general' => [
        'server_error' => 'Ha ocurrido un error inesperado.',
        'not_found' => 'Recurso no encontrado.',
    ],
];
