# Business Requirements Document (BRD)
## Event Management & Planning Module
### School Old Students' Association (OSA) Management System

| Document detail | Value |
|---|---|
| Document type | Business Requirements Document |
| Module | Event Management & Planning |
| Project type | Enhancement to existing system |
| Version | 1.0 |
| Status | Initial Draft – For Stakeholder Review |
| Prepared for | School Old Students' Association |
| Date | 05 December 2026 |

---

## 1. Introduction

### 1.1 Purpose

The purpose of this document is to define the business requirements for introducing an Event Management & Planning Module into the existing School Old Students' Association Management System.

The proposed module will provide a centralised platform to plan, organise, approve, manage, promote and monitor events conducted by the association.

### 1.2 Business Background

The Old Students' Association conducts various activities, including:

- Annual gatherings and reunions.
- Inter-batch sports tournaments.
- Musical shows and entertainment events.
- Fundraising campaigns.
- Educational and career development programmes.
- School development projects.
- Social and community activities.

Event-related activities may involve separate processes for planning, budgeting, participant registration, ticket sales, sponsorship management and financial reporting.

Introducing a dedicated module will help standardise these processes and improve transparency, coordination and accountability.

### 1.3 Business Objectives

| ID | Business objective |
|---|---|
| BO-01 | Centralise all OSA event-related activities. |
| BO-02 | Standardise event planning and approval processes. |
| BO-03 | Improve coordination among organising committees. |
| BO-04 | Simplify event registration and ticket management. |
| BO-05 | Improve financial transparency and accountability. |
| BO-06 | Increase alumni participation and engagement. |
| BO-07 | Improve sponsorship and fundraising management. |
| BO-08 | Provide management-level event performance reports. |

## 2. Project Scope

### 2.1 In Scope

The following business capabilities are proposed.

| ID | Business capability | Description |
|---|---|---|
| BR-01 | Event Management | Create, update, publish and manage events. |
| BR-02 | Event Approval | Review and approve proposed events. |
| BR-03 | Event Planning | Manage event plans, activities and schedules. |
| BR-04 | Committee Management | Assign organisers and responsibilities. |
| BR-05 | Task Management | Assign and track event-related tasks. |
| BR-06 | Budget Management | Prepare and monitor event budgets. |
| BR-07 | Registration Management | Manage event registrations and participants. |
| BR-08 | Ticket Management | Configure ticket categories, pricing and availability. |
| BR-09 | Payment Management | Record and monitor event-related payments. |
| BR-10 | Sponsorship Management | Manage sponsors, packages and contributions. |
| BR-11 | Donation Management | Record event-related donations. |
| BR-12 | Attendance Management | Record participant attendance. |
| BR-13 | Notification Management | Send event announcements and reminders. |
| BR-14 | Reporting | Generate operational and financial reports. |

### 2.2 Out of Scope (Initial Release)

The following items are excluded from the initial scope unless separately approved:

- Hotel and accommodation reservations.
- Transport booking and management.
- Full accounting and general ledger functionality.
- External event management platform integration.
- Automated social media publishing.
- Advanced inventory and asset management.
- Online live-streaming management.

## 3. Stakeholders

| Stakeholder | Responsibilities |
|---|---|
| OSA Executive Committee | Overall governance and decisions |
| OSA President | Strategic oversight |
| OSA Secretary | Event administration and coordination |
| OSA Treasurer | Financial oversight and approvals |
| Event Coordinator | Event planning and execution |
| Finance Committee | Event income and expenditure |
| Sponsorship Committee | Sponsor acquisition and management |
| OSA Members | Participate in events |
| General Public | Participate in public events |
| System Administrator | System configuration and access control |

## 4. Business User Roles

The system should support role-based access according to assigned responsibilities.

| Role | Business responsibilities |
|---|---|
| System Administrator | Manage system configurations and permissions |
| OSA Administrator | Manage all association events |
| Event Approver | Review and approve proposed events |
| Event Coordinator | Manage assigned events |
| Finance Officer | Manage budgets, payments and expenses |
| Ticketing Officer | Manage tickets and registrations |
| Sponsorship Officer | Manage sponsors and sponsorship packages |
| General Member | View events and register |
| Public Participant | Register for publicly available events |

## 5. Detailed Business Requirements

### 5.1 Event Management

**Objective:** Provide a centralised mechanism to create and manage association events.

Business requirements:

- The system shall allow authorised users to create new events.
- Each event shall have a unique event reference.
- Events shall support different categories.
- Events shall maintain basic information, including name, description, date, time and venue.
- Events shall support posters, images and attachments.
- Events shall have configurable participant capacity.
- Events shall support public or member-only visibility.
- The system shall maintain event status and history.
- The system shall allow organisers to duplicate previous events as templates.

### 5.2 Event Approval Workflow

**Objective:** Ensure that events are reviewed and authorised before publication.

Proposed workflow:

1. Event proposal created by an authorised coordinator.
2. Proposal submitted for approval.
3. Authorised committee members review the proposal.
4. Approver approves or rejects the proposal.
5. Rejected proposals are returned with a reason.
6. Approved events become eligible for publication.

Requirements:

- Event proposals shall be submitted for approval.
- Authorised committee members shall review proposals.
- Approvers shall be able to approve or reject proposals.
- Rejections shall include a reason.
- Approved events shall be eligible for publication.
- Changes to approved event details may require re-approval, based on configured rules.
- Approval history shall be maintained.

### 5.3 Event Planning & Coordination

**Objective:** Improve the organisation and execution of events.

Requirements:

- Assign an event coordinator.
- Create an organising committee.
- Assign roles and responsibilities.
- Maintain event schedules and activity timelines.
- Create and assign tasks.
- Set task priorities and deadlines.
- Track task completion.
- Maintain event-related documents and resources.

### 5.4 Event Registration

**Objective:** Allow members and other eligible participants to register for events.

Requirements:

- Support member and non-member registrations.
- Support free and paid registrations.
- Configure registration opening and closing dates.
- Define maximum participant limits.
- Collect relevant participant information.
- Maintain registration status.
- Allow authorised users to manage registrations.
- Generate registration confirmations.
- Maintain participant lists.

### 5.5 Ticket Management

**Objective:** Support ticket-based events and fundraising activities.

Requirements:

- Configure multiple ticket categories.
- Define ticket prices and quantities.
- Define ticket sales opening and closing dates.
- Support multiple tickets in one transaction.
- Generate unique ticket references.
- Support digital ticket generation.
- Support QR-based ticket validation.
- Record offline ticket sales.
- Track issued, sold, cancelled and available tickets.

### 5.6 Financial & Budget Management

**Objective:** Ensure transparency and accountability for event finances.

Requirements:

- Prepare estimated event budgets.
- Categorise estimated expenses.
- Record actual event expenses.
- Record event income from different sources.
- Track ticket revenue.
- Track sponsorship revenue.
- Track donations.
- Record online and offline payments.
- Track outstanding payments.
- Generate event financial statements.
- Compare estimated and actual financial performance.

The system should distinguish between:

- Estimated income.
- Actual income.
- Estimated expenditure.
- Actual expenditure.
- Outstanding receivables.
- Event surplus or deficit.

### 5.7 Sponsorship Management

**Objective:** Manage event sponsors and sponsorship contributions.

Requirements:

- Register sponsors.
- Configure sponsorship packages.
- Record sponsorship commitments.
- Record actual contributions.
- Track outstanding sponsorship amounts.
- Maintain sponsor contact information.
- Upload agreements and supporting documents.
- Track sponsor benefits and fulfilment.

### 5.8 Donation Management

**Objective:** Support fundraising and donation collection associated with events.

Requirements:

- Record individual and corporate donations.
- Support anonymous donations where permitted.
- Record donation amounts and dates.
- Link donations to relevant events.
- Maintain donation references and receipts.
- Generate donation reports.

### 5.9 Attendance Management

**Objective:** Monitor actual event participation.

Requirements:

- Generate attendance lists.
- Support QR-based check-in.
- Support manual attendance recording.
- Record actual attendance.
- Identify registered participants who did not attend.
- Generate attendance reports.

### 5.10 Notifications & Communication

**Objective:** Improve communication with members, organisers and participants.

Requirements:

- Notify members about published events.
- Send registration confirmations.
- Send payment confirmations.
- Send event reminders.
- Notify organisers about pending approvals.
- Notify assigned users about tasks and deadlines.
- Send event cancellation or rescheduling notifications.

### 5.11 Reporting & Analytics

**Objective:** Provide management visibility into event activities and performance.

| Report | Purpose |
|---|---|
| Event Summary | Overview of all events |
| Upcoming Events | Future scheduled events |
| Event Participation | Registered and attended participants |
| Ticket Sales | Ticket sales by category |
| Payment Summary | Payments received and outstanding |
| Event Income | Revenue breakdown |
| Event Expenses | Expenditure breakdown |
| Event Profitability | Surplus or deficit |
| Sponsorship Summary | Sponsor contributions |
| Donation Summary | Donations received |
| Task Progress | Organising committee progress |

## 6. Business Rules

| ID | Business rule |
|---|---|
| BR-001 | Each event must have a unique event reference. |
| BR-002 | Only authorised users can create events. |
| BR-003 | Events must be approved before public publication. |
| BR-004 | Published events must have valid dates and venue information. |
| BR-005 | Registration must respect configured participant limits. |
| BR-006 | Ticket sales must respect ticket availability. |
| BR-007 | All recorded financial transactions must be linked to an event. |
| BR-008 | Financial adjustments must retain an audit history. |
| BR-009 | Cancelled events must retain their historical records. |
| BR-010 | Only authorised finance users can approve or verify financial entries. |

## 7. Non-Functional Business Expectations

| Category | Expectation |
|---|---|
| Security | Access must be controlled by user roles. |
| Usability | Interfaces should be simple for committee members. |
| Performance | Event pages and participant lists should load efficiently. |
| Availability | The module should be accessible during event registration periods. |
| Auditability | Important actions and financial changes should be traceable. |
| Scalability | Support increasing membership and event volumes. |
| Data Integrity | Prevent duplicate and inconsistent transactions. |
| Reporting | Reports should be exportable where appropriate. |

## 8. Proposed Event Lifecycle

| Stage | Activities |
|---|---|
| 1. Initiation | Submit event proposal |
| 2. Approval | Committee reviews and approves |
| 3. Planning | Assign teams, tasks and schedules |
| 4. Budgeting | Prepare and approve budget |
| 5. Preparation | Arrange sponsors, venue and resources |
| 6. Publication | Publish event information |
| 7. Registration | Accept registrations and ticket sales |
| 8. Execution | Conduct event and record attendance |
| 9. Closure | Finalise payments and expenses |
| 10. Evaluation | Generate reports and record feedback |

## 9. Assumptions & Dependencies

- The existing system will provide user authentication.
- The existing member database will be reused.
- Existing role and permission functionality will be extended where necessary.
- Payment gateway integration will depend on existing payment infrastructure and provider capabilities.
- Email, SMS and other notification services will depend on available integrations.
- OSA committee members will provide approval workflows and financial policies.

## 10. Acceptance Criteria

The module will be considered business-ready when:

1. Authorised users can create and submit event proposals.
2. Committee members can review and approve events.
3. Organisers can manage event plans and assigned tasks.
4. Members and eligible external participants can register.
5. Organisers can manage ticket categories and sales.
6. Event income, expenditure and budgets can be tracked.
7. Sponsors and donations can be recorded.
8. Event attendance can be monitored.
9. Management can generate event and financial reports.
10. All critical activities maintain appropriate audit records.

## 11. Open Business Questions – Committee Validation

The following decisions must be confirmed before finalising the BRD.

| ID | Business question | Options / decisions to confirm | Decision |
|---|---|---|---|
| OQ-01 | Who should approve an event? | OSA President / Executive Committee / President + Treasurer / Configurable workflow | Pending |
| OQ-02 | Who can participate in events? | OSA members only / Members and families / Members and public / Depends on event | Pending |
| OQ-03 | How should event finances be handled? | Separate event-level tracking / Integrate with existing OSA finance / Both | Pending |
| OQ-04 | Which ticketing options are required? | Free registration / Paid tickets / Both / Include offline sales | Pending |
| OQ-05 | Should sponsorship management be included? | Full sponsorship management / Basic sponsor records / Not initially | Pending |
| OQ-06 | What is the expected implementation approach? | Complete module in one release / Two phases / Multiple incremental releases | Pending |

## 12. Recommended Next Deliverables

Once the committee validates this BRD, the project documentation should proceed in this order:

| Document | Purpose |
|---|---|
| 1. Final BRD | Approved business requirements |
| 2. SRS | Detailed functional and technical requirements |
| 3. User Stories | Development backlog and acceptance criteria |
| 4. UI/UX Specification | Screen designs and user journeys |
| 5. Database Design | Entities and relationships |
| 6. Development Estimation | Developer effort and timeline |
| 7. QA Test Plan | Test scenarios and acceptance testing |

## 13. Approval & Sign-off

The following stakeholders should review and approve this document before detailed solution design and development begin.

| Role | Name | Signature | Date |
|---|---|---|---|
| OSA President |  |  |  |
| OSA Secretary |  |  |  |
| OSA Treasurer |  |  |  |
| Project Representative |  |  |  |

---

**Document status:** Initial Draft – Pending stakeholder review and business validation.

**Important:** This BRD describes proposed business capabilities. Open questions and assumptions must be validated by the OSA committee before the document is treated as an approved baseline.
