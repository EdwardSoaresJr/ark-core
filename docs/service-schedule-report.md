# Service Schedule

Built on the Core branch `cursor/ro-speed-4a73`. Not installed on ark-staging-01. Not merged. Owner visual acceptance is not declared.

## What changed

The dashboard section formerly called Bay schedule is now Service Schedule.

Settings → Shop → Service Operations stores:

- operation mode: traditional bay shop, solo mobile, mobile fleet, or hybrid
- shop travel buffer in minutes
- trucks, which are resources inside the current shop
- blocked time for a bay, truck, or technician

Existing shops default to traditional bay shop. The migration only adds columns and tables. It ran on PostgreSQL 17.12.

A traditional shop keeps the bay board. A solo mobile shop sees today's route and does not need fictional bays. A fleet opens on trucks and can switch to appointments. A hybrid shop can switch among bays, trucks, and appointments.

Truck overlap, travel buffer, and blocked time are refused on save. The save locks the truck row and checks again. Existing bay and technician overlap stays the current planning warning.

Adding a truck does not create a workstation, location, database, subscription, or license.

## Reuse

Reused:

- bays as workstations
- technicians on appointments
- appointment create, assign, day and week schedule
- booking hours, slot length, and capacity warnings
- appointment requests for pending customer requests
- service location and address already stored on appointments

Not present under those names, so added:

- service trucks
- blocked time
- travel buffer
- operation mode

There is no separate waiting-list table. Pending appointment requests remain the existing request queue.

Paid routing is not used. Travel time is the manual buffer.

## Verification

Local Pest:

- `tests/Feature/Operations/ServiceScheduleTest.php`: 5 tests, 28 assertions, passed
- today surface, owner dashboard tabs, and bay schedule tests passed after the rename
- appointment settings and soft-capacity scheduling tests passed: 29 tests, 167 assertions

PostgreSQL 17.12 migration `2026_12_29_160000_add_service_schedule` completed on a throwaway database. Columns `shop_settings.service_operation_mode`, `shop_settings.service_travel_buffer_minutes`, and `appointments.service_truck_id` exist, with tables `service_trucks` and `schedule_blocks`.

Four synthetic shops, each in its own PostgreSQL database:

| Shop | Database | Result |
| --- | --- | --- |
| Two-bay shop | `ark_ss_bay` | Bay board, no trucks |
| Solo mobile | `ark_ss_solo` | Route with addresses, one truck, zero workstations |
| Five-truck fleet | `ark_ss_fleet` | Five trucks, trucks view and appointments view |
| Hybrid, two bays and three trucks | `ark_ss_hybrid` | Bays, trucks, and appointments |

The bay shop database has zero trucks. The fleet database has five. A truck added in one shop database is not visible in another.

Authenticated captures from a local instance, not staging, are in `media/service-schedule/`. Desktop is 1440, tablet 768, phone 390. Phone pages reported no sideways overflow.

PR 636 reference 91 is the traditional mobile shop dashboard and still labels the section Bay schedule. The bay-shop phone capture keeps that dashboard structure, stacked appointment rows, and the required Service Schedule heading. References 92–110 are later repair-order steps and were not redesigned here.

## Not done

- Not deployed to staging or production
- Stancl Core pin unchanged
- PR 636 not merged
- Day and week schedule pages still use the existing bay allocation board; truck lanes on those pages are not a separate rewrite
- Blocked-time settings currently take a resource id
- Multi-resource booking is bay or truck plus technician, not a separate equipment catalog
