# Access, requests to HQ, and branch control

Date: 2026-12-20. Status: approved by the owner. Built in four phases, each live when it's done.

## What the owner asked for

1. Every admin account sees **what it can manage** and **what it can ask HQ for**.
2. A **branch manager** fully runs their branch from their own account: the drive-thru menu, the colours and
   logo, and the branch's look.
3. A branch either **follows its brand's menu** or **runs its own**.
4. The system **picks the nearest branch** and **tells the customer** which one.

## Decisions (owner, 2026-12-20)

| Question | Decision |
|---|---|
| Who is the "super admin"? | The company's **HQ admin**. There is no platform level above companies. |
| A branch's new logo or colours | Saved as a **request with a preview**. They go live when HQ approves. |
| Branch managers and the menu | They **edit their branch's own menu freely**. On a **shared** menu they set prices, hide items and mark them sold out; a change to the shared dishes themselves goes to **HQ as a request**. |

## Roles today

| Role | Sees | Changes |
|---|---|---|
| HQ admin | Every brand and branch of the company | Everything |
| Brand manager | Their brands and those brands' branches | Brands (not create/delete), branches, menu, marketing |
| Branch manager | Their branches, and those branches' brands (view only) | Their branch: hours, status, zone, drive-thru, branch prices and sold-out, branch settings |

## Phase 1: My access and requests to HQ

- **Capability list** (`App\Domain\Access\Capabilities`): every admin area, with its sidebar group and the
  page or resource behind it. Whether a user has an area is read from that page's own access check, so the
  list can never claim more than the panel allows.
- **My access** page (every panel role):
  - the account's role and scope (which brands and branches);
  - the areas it can use, each linking to that area;
  - the areas it can't use, each with **Ask HQ**;
  - a general **Request something else**;
  - the account's own requests and their answers.
- **Requests** (`access_requests`): who asked, for which brand or branch, the type (`access`, `feature`, later
  `branch_look` and `menu_change`), the subject and message, any payload, the status
  (pending, approved, declined, withdrawn) and HQ's note.
  - HQ sees every request of its company, with a count of pending ones in the sidebar, and approves or
    declines with a note.
  - Others see only their own requests and can withdraw a pending one.
- **Bell notifications** in the admin: HQ admins on each new request, and the requester on the answer.
- Approving an **access** request records HQ's decision. HQ then gives the access from **Users**. Requests
  with a payload (the branch look, a menu change) apply themselves on approval; that comes in phases 2 and 3.

## Phase 2: Branch look

- Branches get an optional `logo_path`, `cover_path`, `colors` and `tagline`. An empty field follows the brand.
- The branch manager edits them on the branch's **Look** tab. Saving creates a `branch_look` request with
  before-and-after previews; HQ approves and the look goes live.
- The storefront API sends the chosen branch's effective look (branch over brand), so the apps need no change.

## Phase 3: Shared or branch-own menus

- A **menu** belongs to a brand. The brand menu is shared by default. A branch can switch to a menu of its own,
  copied from the brand menu to start.
- On its own menu, a branch manager adds, edits and removes categories, dishes and options.
- On a shared menu, the existing branch prices and sold-out marks stay; editing a shared dish sends a
  `menu_change` request.
- Each dish gets **where it's sold**: delivery, pickup, drive-thru. This gives a drive-thru menu without
  keeping a second menu.

## Phase 4: Nearest branch

- The app shows **"We picked the nearest branch: West Bay · 2.4 km"** with **Change branch**, listing the brand's
  branches with their distance and whether each is open now.
- Pickup and drive-thru use the branch the customer picked; the API already accepts it.
- Branches that only do pickup or drive-thru (no delivery zone) can be found for those order types.
