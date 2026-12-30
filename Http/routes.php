<?php

Route::group([
    'middleware' => ['web', 'auth'],
    'prefix'     => \Helper::getSubdirectory(),
    'namespace'  => 'Modules\LightPM\Http\Controllers',
], function () {
    // Projects & Tasks Dashboard
    Route::get('/lightpm', 'LightPMController@dashboard')->name('lightpm.dashboard');

    // Task attributes & lifecycle
    Route::post('/lightpm/tasks/{id}/save', 'LightPMController@saveTask')->name('lightpm.tasks.save');
    Route::post('/lightpm/tasks/{id}/submit', 'LightPMController@submitTask')->name('lightpm.tasks.submit');
    Route::post('/lightpm/tasks/{id}/accept', 'LightPMController@acceptTask')->name('lightpm.tasks.accept');
    Route::post('/lightpm/tasks/{id}/rework', 'LightPMController@reworkTask')->name('lightpm.tasks.rework');

    // Group subtasks / checklist
    Route::post('/lightpm/tasks/{id}/subtasks', 'LightPMController@addSubtask')->name('lightpm.subtasks.add');
    Route::post('/lightpm/subtasks/{subtaskId}/complete', 'LightPMController@completeSubtask')->name('lightpm.subtasks.complete');
    Route::post('/lightpm/subtasks/{subtaskId}/reopen', 'LightPMController@reopenSubtask')->name('lightpm.subtasks.reopen');
    Route::post('/lightpm/subtasks/{subtaskId}/delete', 'LightPMController@deleteSubtask')->name('lightpm.subtasks.delete');
    Route::post('/lightpm/subtasks/{subtaskId}/promote', 'LightPMController@promoteSubtask')->name('lightpm.subtasks.promote');

    // Lightweight Projects (Portfolios)
    Route::post('/lightpm/projects', 'LightPMController@createProject')->name('lightpm.projects.create');
    Route::post('/lightpm/projects/{id}', 'LightPMController@updateProject')->name('lightpm.projects.update');

    // Admin settings (mailbox binding & virtual no-IMAP mailboxes)
    Route::post('/lightpm/settings', 'LightPMController@saveSettings')->name('lightpm.settings.save');
});
