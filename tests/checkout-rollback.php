<?php
/** Evita guardar el saldo en memoria de un pago cuya transacción fue revertida. */
namespace Drupal\commerce_order\Entity { interface OrderInterface {} }
namespace Drupal\Core\Database {
  class Connection {
    public bool $rolledBack = false;
    public function startTransaction() {
      return new class($this) {
        public function __construct(private Connection $db) {}
        public function rollBack() { $this->db->rolledBack = true; }
        public function commitOrRelease() {}
      };
    }
  }
}
namespace Drupal\Core\Entity { interface EntityTypeManagerInterface {} }
namespace Drupal\Core\Lock { interface LockBackendInterface {} }
namespace Drupal\Core\Messenger { interface MessengerInterface {} }
namespace Drupal\Core {
  class Url {
    public static function fromRoute(...$args) { return new self(); }
    public function toString() { return '/cart'; }
  }
}
namespace Drupal\commerce\Response { class NeedsRedirectException extends \RuntimeException {} }
namespace Drupal\vet_api\Service { class ProductCatalog { public function stock($variation) { return 10; } } }
namespace Drupal\vet_api\Response { class OffsitePaymentRedirect extends \Drupal\commerce\Response\NeedsRedirectException {} }
namespace {
require __DIR__.'/../drupal/web/modules/custom/vet_api/src/Service/CheckoutStockGuard.php';
class FixtureOrder implements \Drupal\commerce_order\Entity\OrderInterface {
  public string $state = 'draft';
  public float $paid = 0;
  public string $step = 'payment';
  public static $saved;
  public function id() { return 71; }
  public function getState() { return new class($this->state) {
    public function __construct(private string $id) {}
    public function getId() { return $this->id; }
  }; }
  public function getItems() { return [new class {
    public function getPurchasedEntity() { return new class {
      public function isPublished() { return true; }
      public function id() { return 1; }
    }; }
    public function getQuantity() { return 1; }
  }]; }
  public function unlock() {}
  public function set($name, $value) { if ($name === 'checkout_step') $this->step = $value; }
  public function save() { self::$saved = clone $this; }
}
$db = new \Drupal\Core\Database\Connection();
$original = new FixtureOrder();
$stored = clone $original;
$storage = new class($stored) {
  public function __construct(public FixtureOrder $stored) {}
  public function loadUnchanged($id) { return clone $this->stored; }
  public function load($id) { return new \stdClass(); }
};
$manager = new class($storage) implements \Drupal\Core\Entity\EntityTypeManagerInterface {
  public function __construct(private $storage) {}
  public function getStorage($name) { return $this->storage; }
};
$lock = new class implements \Drupal\Core\Lock\LockBackendInterface {
  public array $released = [];
  public function acquire(...$args) { return true; }
  public function release($key) { $this->released[] = $key; }
};
$messenger = new class implements \Drupal\Core\Messenger\MessengerInterface {
  public function addError($message) {}
};
$guard = new \Drupal\vet_api\Service\CheckoutStockGuard($lock, $db, $manager, new \Drupal\vet_api\Service\ProductCatalog(), $messenger);
try {
  $guard->complete($original, function () use ($original): array {
    $original->paid = 6.50;
    throw new \Drupal\commerce\Response\NeedsRedirectException('/checkout/71/order_information');
  });
  throw new \RuntimeException('No propagó la redirección');
}
catch (\Drupal\commerce\Response\NeedsRedirectException) {}
if (!$db->rolledBack || FixtureOrder::$saved->paid !== 0.0 || FixtureOrder::$saved->step !== 'order_information' || count($lock->released) !== 2) {
  throw new \RuntimeException('El rollback guardó importes obsoletos o no liberó los bloqueos.');
}
echo "OK: la reversión conserva el saldo real del pedido y libera sus bloqueos.\n";
}
