<?php

return [
    'project' => [
        'member' => [
            'add' => 'You have been added to :project',
            'remove' => 'You have been removed from :project',
        ],
        'leader' => [
            'add' => 'You have been appointed as the project leader of :project',
            'remove' => 'You have been removed as the project leader of :project',
        ],
        'budget' => [
            'add' => 'You have received budget access in :project',
            'remove' => 'Your budget access in :project has been revoked',
            'new_verify_request' => 'New verification request',
            'delete_verify_request' => 'Verification request deleted',
            'verify_removed' => 'Verification in budget revoked',
            'fixed' => 'Budget finalized',
            'unfixed' => 'Finalization in budget revoked',
        ],
        'key_visual' => [
            'width' => 'The width of the Key Visual should be at least 1080px.',
        ],
        'file' => [
            'permission_add' => 'A document has been shared with you',
            'changed' => 'A document has been changed',
            'deleted' => 'A document has been deleted'
        ],
        'delete' => ':project has been deleted',
        'delete_with_events' => ':project with :count events has been deleted',
    ],
    'contract' => [
        'add' => 'A contract has been shared with you',
        'delete' => 'A contract has been deleted',
        'task_assigned' => 'New contract task for you: :task',
        'task_contract' => 'Contract: :contract',
        'task_deadline' => 'Deadline: :date',
    ],
    'project_assignment' => [
        'dissolved_by_free_day' =>
            'Project assignment of :workerName for :projectName dissolved by a free day entry',
        'dissolved_by_reschedule' =>
            'Project assignment of :workerName for :projectName dissolved because the project was rescheduled',
        'person_assigned' => 'New project assignment: :projectName',
        'person_assigned_bundled' => ':count new project assignments',
        'person_removed' => 'Project assignment removed: :projectName',
        'person_removed_bundled' => ':count project assignments removed',
        'person_wish_accepted' => 'Project wish accepted: :projectName',
        'person_wish_accepted_bundled' => ':count project wishes accepted',
        'removed_reason_reschedule' => 'Rescheduling',
    ],
    'shift' => [
        'without_event' => 'Shift without event',
        'without_project' => 'Shift without project',
        'add' => 'You have been added to :shift',
        'remove' => 'You have been removed from :shift',
        'locked' => 'Shift schedule finalized',
        'short_break' => 'Rest time not met',
        'locked_changes' => ':craftAbbreviation · :projectName: Shift changed despite commitment',
        'new_shift_add' => ':craftAbbreviation · :craftName: You have been assigned to a shift',
        'conflict' => 'Conflict with your shift',
        'conflict_text' => ':username has scheduled you on :date :from - :to contrary to your original entry.',
        'conflict_text_committed' =>
            'You are scheduled on :date :from - :to contrary to your original entry. ' .
            'Who made the assignment was not recorded; the shift was committed by :username.',
        'conflict_text_unknown' =>
            'You are scheduled on :date :from - :to contrary to your original entry. ' .
            'Who made the assignment was not recorded.',
        'deleted_where_locked' => ':craftAbbreviation · :projectName: Shift deleted despite commitment',
        'shift_staffing' => ':craftAbbreviation · :projectName: You have been assigned to a shift',
        'conflict_shift' => 'Shift conflict :date :from - :to',
        'conflict_shift_withName' => 'Shift conflict :date :craftName :craftAbbreviation',
        'your_short_break' => 'You have been scheduled with insufficient rest time',
        'worker_short_break' => 'Person scheduled with insufficient rest time',
        'more_than_ten_days' => 'You have been scheduled for more than 10 consecutive days',
        'worker_more_than_ten_days' => 'Person scheduled for more than 10 consecutive days',
        'shift_staffing_deleted' => ':craftAbbreviation · :projectName: You have been removed from a shift',
        // 'open_demand' => 'Der Termin :event hat noch :count offene Stellen',
        'open_demand' => 'The event :event still has :count open positions',
        // open_demand_description' =>
        // 'Der Termin :event hat noch :count offene Stellen für die Gewerk :craft :shift_start - :shift_end',
        'open_demand_description' =>
            'The event :event still has :count open positions for the craft :craft :shift',
        'worktime-request' => [
            'new-request' => 'New work time change request',
            'link-to-request' => 'Link to request',
            'old-new-time' =>
                'The requested change to working hours for :user: ' .
                'from :start_time to :end_time.',
        ],
        'new_commit_request_title' => 'New shift plan request',
        'new_commit_request' => 'New shift plan request :craft (week :week, :start_time – :end_time) from :user',
        'link_label_new_commit_request' => 'Go to request',
        'commit_request_approved' => 'Shift plan request :craft (week :week) was approved',
        'commit_request_rejected' => 'Shift plan request :craft (week :week) was rejected',
        'commit_request_comment' => 'Note from :user: :comment',
        'commit_request_deadline_title' => 'Deadline for shift plan request :craft (week :week) reached',
        'commit_request_deadline' =>
            'The deadline of :days days for submitting the shift plan for week :week ' .
            '(:start_time – :end_time) in craft :craft has been reached. ' .
            'Please submit a shift plan request.',
        'link_label_commit_request_deadline' => 'Go to shift plan',
        // Commit (workflow approval, direct commit, bulk) — sent to every person with a shift
        'locked_craft_week' => 'Your shift schedule :craft week :week/:year has been finalized',
        'link_label_own_operation_plan' => 'Go to my operation plan',
        'link_label_shift_plan' => 'Go to shift plan',
        'commit_request_rejected_rollback' =>
            'The shifts of this request have been reset to their state before the request.',
        'confirmation_accepted' => ':workerName has accepted the shift :craftAbbreviation on :date',
        'confirmation_declined' => ':workerName has declined the shift :craftAbbreviation on :date',
        'confirmation_comment' => 'Comment: :comment',
        'confirmation_by_proxy' => 'Recorded by :userName',
    ],
    'event' => [
        'conflict' => 'Event conflict',
        'conflict_text' => 'Conflict event booked: :date_time',
        'new_room_request' => 'New room request',
        'admin_message' => 'Message from room admin',
        'room_request_with_changed_room' => 'Room request with room change confirmed',
        'room_change_confirmed' => 'Room change confirmed',
        'new_message' => 'New message regarding room request',
        'room_request_accept' => 'Room request confirmed',
        'room_request_declined' => 'Room request declined',
        'room_change_request_declined' => 'Change of room booking declined, the event keeps its confirmed booking',
        'deleted' => 'Event cancelled'
    ],
    'ai_assistant' => [
        'created' => '{1} Event created (via assistant)|[2,*] :count events created (via assistant)',
        'updated' => '{1} Event changed (via assistant)|[2,*] :count events changed (via assistant)',
        'deleted' => '{1} Event deleted (via assistant)|[2,*] :count events deleted (via assistant)',
        'reverted' => '{1} Event undone (via assistant)|[2,*] :count events undone (via assistant)',
    ],
    // Same summary for recipients without AI access — without any AI reference (ARTWORK-352)
    'event_batch' => [
        'created' => '{1} Event created|[2,*] :count events created',
        'updated' => '{1} Event changed|[2,*] :count events changed',
        'deleted' => '{1} Event deleted|[2,*] :count events deleted',
        'reverted' => '{1} Event undone|[2,*] :count events undone',
    ],
    'moneySource' => [
        'add_permission' => 'You have been granted access to :moneySource',
        'remove_permission' => 'Your access to :moneySource has been revoked',
        'deleted' => 'Funding source/group :moneySource has been deleted'
    ],
    'scheduling' => [
        'deadline_tomorrow' => 'Deadline of :checklist is reached tomorrow',
        'deadline_over' => ':checklist has exceeded its deadline',
        'new_tasks' => ':count new tasks for you in: :checklists',
        'changes_project' => 'There have been changes to :project',
        'changes_task' => 'Changes to :task',
        'changes_room' => 'Changes to :room',
        'changes_event' => 'Event changed',
        'public_changes_project' => 'Publicity-relevant changes to :project',
        'changes_vacation' => 'Availability changed'
    ],
    'keyWords' => [
        'concerns' => 'Concerns:',
        'concerns_shift' => 'Concerns shift:',
        'your_shift' => 'Your shift:',
        'not_available' => ':username is not available',
        'time_room' => 'Time period:',
        'time_period' => 'Period: :from :to',
        'concerns_time_period' => 'Concerns period: :start - :end',
    ],
    'department' => [
        'delete' => 'Team :department has been deleted',
        'add' => 'You have been added to team :department',
        'remove' => 'You have been removed from team :department',
    ],
    'room' => [
        'leader' => [
            'add' => 'You have been appointed as the room admin of :room',
            'remove' => 'You have been removed as the room admin of :room'
        ],
    ],
    'request-verification' => [
        'new' => 'New request for planned event',
        'open-index' => 'Planning event requests open',
        'approved-finished' => 'Planning event request approved and completed',
        'approved-finished-by' => 'Planning event request approved and completed by :name',
        'user-approved' => 'Planning event request approved by :name',
        'event-verification-description' => 'The planned event ":event" has been approved',
        'user-rejected' => 'Planning event request rejected by :name',
    ],
    'inventory_article_changed_title' => 'Inventory article changed: :articleName',
    'inventory_article_changed_description' => 'The article ":articleName" or one of its status values has changed.',
    'inventory_article_overbooked_title' => 'Article ":articleName" in your material issue ":issueName" is now overbooked',
    'inventory_article_overbooked_description' => 'The article ":articleName" in your material issue ":issueName" is now overbooked.',
    'material_issue' => 'Material issue: :issueName',
    'material' => [
        'return_due_title' => 'Return date reached: :issueName',
        'return_due_description' => 'The external material issue to ":externalName" was due for return on :date. '
            . 'Please confirm the return or report that the material has not been returned yet.',
    ],
    'inventory_shop_request' => [
        'title' => 'New shop request from :name',
        'description' => ':name requested :count articles via the shop.',
        'link' => 'Open shop requests',
    ],
];
