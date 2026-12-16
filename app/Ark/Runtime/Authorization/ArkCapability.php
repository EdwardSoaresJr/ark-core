<?php

namespace App\Ark\Runtime\Authorization;

enum ArkCapability: string
{
    case ProductionAccess = 'production.access';
    case OperationsAccess = 'operations.access';
    case CustomersManage = 'customers.manage';
    case DirectoryManage = 'directory.manage';
    case VehiclesManage = 'vehicles.manage';
    case RepairOrdersView = 'repair_orders.view';
    case RepairOrdersManage = 'repair_orders.manage';
    case RepairOrdersLifecycle = 'repair_orders.lifecycle';
    case RepairOrdersCloseout = 'repair_orders.closeout';
    case RepairOrdersDestructive = 'repair_orders.destructive';
    case EstimatesView = 'estimates.view';
    case EstimatesManage = 'estimates.manage';
    case EstimateDocumentsManage = 'estimate_documents.manage';
    case PricingOverride = 'pricing.override';
    case CannedJobsCreate = 'canned_jobs.create';
    case CannedJobsManage = 'canned_jobs.manage';
    case CannedJobsPricing = 'canned_jobs.pricing';
    case ProcurementCancel = 'procurement.cancel';
    case FinancialView = 'financial.view';
    case FinancialManage = 'financial.manage';
    case SettingsManage = 'settings.manage';
    case StaffManage = 'staff.manage';
    case PortalAccess = 'portal.access';
    case CommunicationsInternalView = 'communications.internal.view';
    case CommunicationsInternalManage = 'communications.internal.manage';
    case CommunicationsCollaborate = 'communications.collaborate';
    /** Archive, restore, mark Spam, restore Spam. */
    case CommunicationsOrganize = 'communications.organize';
    /** Personal pin/unpin for conversations the user can already view. */
    case CommunicationsPinPersonal = 'communications.pin_personal';
    /** Shop-wide pin/unpin (does not grant conversation access). */
    case CommunicationsPinShop = 'communications.pin_shop';
    /** Soft-delete a message from ordinary view (content retained). */
    case CommunicationsSoftDelete = 'communications.soft_delete';
    /** See deleted-message tombstones / audit metadata. */
    case CommunicationsViewDeleted = 'communications.view_deleted';
    /** Restore a soft-deleted message. */
    case CommunicationsRestoreDeleted = 'communications.restore_deleted';
    /** Request permanent deletion (purge) of a message. */
    case CommunicationsRequestPurge = 'communications.request_purge';
    /** Approve or reject purge requests (not granted to requestor by default). */
    case CommunicationsReviewPurge = 'communications.review_purge';
    /** Execute an approved purge after retention/protection checks. */
    case CommunicationsExecutePurge = 'communications.execute_purge';
    case AttentionView = 'attention.view';
    case AttentionManage = 'attention.manage';
    case ScoreboardOperationalView = 'scoreboard.operational.view';
    case ScoreboardFinancialView = 'scoreboard.financial.view';
    case ScoreboardQueuesView = 'scoreboard.queues.view';
    case ScoreboardFollowUpWork = 'scoreboard.follow_up.work';
    case ScoreboardDrilldownView = 'scoreboard.drilldown.view';
}
