<?php
// File: result_system/teacher_presence_tracker.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$hasPresenceIdentity =
    !empty($_SESSION['user_id'])
    || !empty($_SESSION['teacher_id'])
    || !empty($_SESSION['id'])
    || !empty($_SESSION['username'])
    || !empty($_SESSION['login_id']);

if ($hasPresenceIdentity):

$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$trackerDir   = realpath(__DIR__);

$presenceBaseUrl = '';

if (
    $documentRoot !== false
    && $trackerDir !== false
    && strpos($trackerDir, $documentRoot) === 0
) {
    $relativeDir = substr(
        $trackerDir,
        strlen($documentRoot)
    );

    $presenceBaseUrl = str_replace(
        DIRECTORY_SEPARATOR,
        '/',
        $relativeDir
    );
}

$presenceBaseUrl = '/' . trim($presenceBaseUrl, '/');
$presenceEndpoint = $presenceBaseUrl . '/teacher_presence_ping.php';
?>
<script>
(function () {
    'use strict';

    if (window.__teacherPresenceTrackerLoaded) {
        return;
    }

    window.__teacherPresenceTrackerLoaded = true;

    /*
     * শুধু actual Teacher Mark Entry page track হবে।
     */
    const allowedPresencePages = [
        'mark_entry_subject.php',
        'mark_entry_class_teacher.php'
    ];

    const currentPresencePage =
        window.location.pathname
            .split('/')
            .pop()
        || '';

    if (
        !allowedPresencePages.includes(
            currentPresencePage
        )
    ) {
        return;
    }

    const endpoint =
        <?php echo json_encode(
            $presenceEndpoint,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ); ?>;

    function selectedText(selector) {
        const el = document.querySelector(selector);
        if (!el || el.tagName !== 'SELECT') return '';

        const option = el.options[el.selectedIndex];
        if (!option) return '';

        const text = String(option.textContent || '').trim();

        if (
            text === ''
            || text.includes('নির্বাচন')
            || text.includes('বাছুন')
            || text.includes('প্রথমে')
        ) {
            return '';
        }

        return text;
    }

    function fieldValue(selector) {
        const el = document.querySelector(selector);
        return el ? String(el.value || '').trim() : '';
    }

    function currentContext() {
        const page =
            window.location.pathname
                .split('/')
                .pop()
            || 'index.php';

        const labels = {
            'mark_entry.php': 'Mark Entry',
            'mark_entry_subject.php': 'Subject Teacher Mark Entry',
            'mark_entry_class_teacher.php': 'Class Teacher Mark Entry',
            'teacher_dashboard.php': 'Teacher Dashboard',
            'profile.php': 'Profile',
            'view_result.php': 'View Result',
            'index.php': 'Dashboard'
        };

        return {
            current_page: page,
            page_label: labels[page] || document.title || page,
            exam_name:
                selectedText('select[name="exam_id"]')
                || selectedText('#exam_select'),
            class_name:
                fieldValue('#class_select')
                || fieldValue('select[name="class_name"]')
                || selectedText('#class_select')
                || selectedText('select[name="class_name"]'),
            section_name:
                fieldValue('#section_select')
                || fieldValue('select[name="section_name"]')
                || selectedText('#section_select')
                || selectedText('select[name="section_name"]'),
            subject_name:
                selectedText('#subject_select')
                || selectedText('select[name="subject_id"]')
                || selectedText('select[name="subject_name"]')
        };
    }

    async function teacherPresencePing() {
        try {
            const response =
                await fetch(
                    endpoint,
                    {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type':
                                'application/x-www-form-urlencoded; charset=UTF-8',
                            'X-Requested-With':
                                'XMLHttpRequest'
                        },
                        body:
                            new URLSearchParams(
                                currentContext()
                            ).toString(),
                        cache: 'no-store'
                    }
                );

            const result = await response.json();

            window.__teacherPresenceLastResult = result;

            if (window.__teacherPresenceDebug) {
                console.log(
                    'Teacher Presence Ping:',
                    result,
                    'Endpoint:',
                    endpoint
                );
            }

            return result;

        } catch (error) {
            window.__teacherPresenceLastResult = {
                ok: false,
                error: String(error)
            };

            if (window.__teacherPresenceDebug) {
                console.error(
                    'Teacher Presence Error:',
                    error,
                    'Endpoint:',
                    endpoint
                );
            }

            return null;
        }
    }

    function startPresence() {
        teacherPresencePing();

        setInterval(
            teacherPresencePing,
            10000
        );
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            startPresence,
            { once: true }
        );
    } else {
        startPresence();
    }

    document.addEventListener(
        'visibilitychange',
        function () {
            if (document.visibilityState === 'visible') {
                teacherPresencePing();
            }
        }
    );

    window.addEventListener(
        'focus',
        teacherPresencePing
    );

    document.addEventListener(
        'change',
        function (event) {
            if (!event.target) {
                return;
            }

            const id = event.target.id || '';
            const name = event.target.name || '';

            if (
                [
                    'class_select',
                    'section_select',
                    'subject_select',
                    'exam_select'
                ].includes(id)
                ||
                [
                    'exam_id',
                    'class_name',
                    'section_name',
                    'subject_id',
                    'subject_name'
                ].includes(name)
            ) {
                setTimeout(
                    teacherPresencePing,
                    300
                );
            }
        }
    );

    window.teacherPresencePing = teacherPresencePing;
    window.teacherPresenceEndpoint = endpoint;
})();
</script>
<?php endif; ?>
