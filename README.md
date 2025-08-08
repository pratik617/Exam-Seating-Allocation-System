## Setup
1. composer install
2. cp .env.example .env (set DB)
3. php artisan key:generate
4. php artisan migrate --seed
5. php artisan serve

## Usage
- CLI
  php artisan allocate:seats
  Options: --no-dept, --no-subj, --no-gender

- API
  GET /api/seating-preview?dept_sep=1&subject_mix=1&gender_balance=1
  GET /api/seating-export/{roomName}  (CSV)

- UI
  Visit /seating-ui for a Bootstrap preview.

## Assumptions & Constraint strategies
- Department separation and subject mixing are enforced by adjacency checks. When impossible, the allocator progressively relaxes subject mixing first, then department separation and logs warnings.
- Gender balance is a soft constraint: default threshold 70%. If placing any student would exceed threshold, candidate is penalized but may still be placed if no other options exist; warnings are produced when relaxations happen.
- Special-needs students are placed at edges/corners; adjacent seats are blocked (left empty).
- Any unseated students are returned in warnings (not allocated).

## Files of interest
- app/Services/SeatingAllocator.php
- app/Console/Commands/AllocateSeats.php
- routes/api.php, routes/web.php
- resources/views/seating-preview.blade.php