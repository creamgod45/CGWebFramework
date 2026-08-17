<?php

return [
    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',

    'welcome' => 'Welcome back, :name',
    'logout' => 'You have been logged out.',
    'logout_button' => 'Logout',

    'registered' => [
        'title' => 'Registration complete',
        'message' => 'Your account is ready. A verification email will be sent to :email.',
        'start' => 'Get started',
        'resend' => 'Resend verification',
    ],

    'verification' => [
        'title' => 'Verify your email',
        'notice' => 'A verification link was sent to :email. Open it to finish verification.',
        'done' => 'Email verified.',
        'sent' => 'Verification email sent to :email.',
        'already' => 'This account is already verified.',
        'disabled' => 'Email verification is not enabled (User does not implement MustVerifyEmail).',
    ],
];
