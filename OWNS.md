# What this plugin owns

Hexa PR Wire's own website: customers, the list of publications, release editing, feeds and delivery.

- `namespace HexaPrWire\Core`: its own code.
- `hprwc/v1`: its own REST address.
- `hprwc_approved_destination_hosts`: its own list of sites a release may be sent to.
- `hprwc_deleted_releases`: its own record of deleted releases.
- `hprwc_podcasts`: its own list of podcasts that send releases.

## How to call it

- Call `HexaPrWire\Core\Admin\CustomerProfile`: a customer's details.
- Call `HexaPrWire\Core\Customer\ReleaseOwner`: who owns a release.
- Call `hprwc_customer_default_price`: the hook that sets a customer's usual price.
